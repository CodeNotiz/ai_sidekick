<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\AiSidekick\Command;

use OCA\AiSidekick\AppInfo\Application;
use OCP\Config\IUserConfig;
use OCP\Config\ValueType;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IAppConfig;
use OCP\IDBConnection;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Bis Version 1.6.2 hieß die App-ID „mammouth_assistant“. Für Nextcloud ist das eine
 * andere App, deshalb kopiert dieser Befehl deren Daten. Die alten Daten bleiben unverändert.
 */
class ImportOldApp extends Command {
	public const OLD_APP = 'mammouth_assistant';
	public const DONE = 'old_app_imported';
	/** Diese Einträge verwaltet Nextcloud selbst. */
	private const SKIP = ['enabled', 'installed_version', 'types'];

	public function __construct(
		private IDBConnection $db,
		private IUserConfig $userConfig,
		private IAppConfig $appConfig,
	) {
		parent::__construct();
	}

	protected function configure(): void {
		$this->setName('ai_sidekick:import-old-app')
			->setDescription('Copies chats, API keys, templates and settings from the former app mammouth_assistant. The old data is kept.');
	}

	protected function execute(InputInterface $input, OutputInterface $output): int {
		if ($this->appConfig->getValueBool(Application::APP_ID, self::DONE)) {
			$output->writeln('The data of the old app has already been imported.');
			return self::SUCCESS;
		}
		if (!$this->db->tableExists('mammouth_chats') || !$this->db->tableExists('mammouth_messages')) {
			$output->writeln('No data of the old app was found.');
			return self::SUCCESS;
		}
		// Alles oder nichts, damit nach einem Abbruch nichts doppelt ankommt.
		$this->db->beginTransaction();
		try {
			[$chats, $messages] = $this->copyChats();
			$users = $this->copyUserConfig();
			$this->copyAppConfig();
			$this->appConfig->setValueBool(Application::APP_ID, self::DONE, true);
			$this->db->commit();
		} catch (\Throwable $e) {
			$this->db->rollBack();
			$output->writeln('<error>Nothing was imported: ' . $e->getMessage() . '</error>');
			return self::FAILURE;
		}
		$output->writeln("Imported: $chats chats, $messages messages, settings of $users users.");
		return self::SUCCESS;
	}

	/** @return array{int, int} */
	private function copyChats(): array {
		$chats = $messages = $last = 0;
		while (($rows = $this->rows('mammouth_chats', 'id', $last, 200)) !== []) {
			foreach ($rows as $row) {
				$last = (int)$row['id'];
				$chatId = $this->insert('ai_sidekick_chats', [
					'user_id' => $row['user_id'],
					'title' => $row['title'],
					'model' => $row['model'],
					'updated_at' => (int)$row['updated_at'],
				]);
				$chats++;
				$messages += $this->copyMessages($last, $chatId);
			}
		}
		return [$chats, $messages];
	}

	private function copyMessages(int $oldChatId, int $newChatId): int {
		$count = $last = 0;
		// Kleine Portionen, denn eine Nachricht kann den Text ganzer Dateien enthalten.
		while (($rows = $this->rows('mammouth_messages', 'id', $last, 20, $oldChatId)) !== []) {
			foreach ($rows as $row) {
				$last = (int)$row['id'];
				$this->insert('ai_sidekick_messages', [
					'chat_id' => $newChatId,
					'role' => $row['role'],
					'content' => $row['content'],
					'attachments' => $row['attachments'],
					'file_text' => $row['file_text'],
					'model' => $row['model'],
					'cost' => $row['cost'],
					'finish' => $row['finish'],
					// Die Spalte gibt es erst seit 1.6.0.
					'steps' => $row['steps'] ?? null,
					'created_at' => (int)$row['created_at'],
				]);
				$count++;
			}
		}
		return $count;
	}

	private function rows(string $table, string $key, int $after, int $limit, ?int $chatId = null): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($table)
			->where($qb->expr()->gt($key, $qb->createNamedParameter($after, IQueryBuilder::PARAM_INT)))
			->orderBy($key, 'ASC')
			->setMaxResults($limit);
		if ($chatId !== null) {
			$qb->andWhere($qb->expr()->eq('chat_id', $qb->createNamedParameter($chatId, IQueryBuilder::PARAM_INT)));
		}
		$result = $qb->executeQuery();
		$rows = $result->fetchAll();
		$result->closeCursor();
		return $rows;
	}

	private function insert(string $table, array $values): int {
		$qb = $this->db->getQueryBuilder();
		$qb->insert($table)->values(array_map(
			static fn (mixed $value) => $qb->createNamedParameter($value, is_int($value) ? IQueryBuilder::PARAM_INT : IQueryBuilder::PARAM_STR),
			$values,
		));
		$qb->executeStatement();
		return $qb->getLastInsertId();
	}

	/** Was in der neuen App schon eingestellt ist, bleibt. */
	private function copyUserConfig(): int {
		$old = self::OLD_APP;
		$new = Application::APP_ID;
		$config = $this->userConfig;
		$users = $config->getUserIds($old);
		foreach ($users as $user) {
			foreach ($config->getKeys($user, $old) as $key) {
				if ($config->hasKey($user, $new, $key, null)) {
					continue;
				}
				$lazy = $config->isLazy($user, $old, $key);
				$flags = $config->getValueFlags($user, $old, $key, $lazy);
				match ($config->getValueType($user, $old, $key, $lazy)) {
					ValueType::ARRAY => $config->setValueArray($user, $new, $key, $config->getValueArray($user, $old, $key, [], $lazy), $lazy, $flags),
					ValueType::BOOL => $config->setValueBool($user, $new, $key, $config->getValueBool($user, $old, $key, false, $lazy), $lazy),
					ValueType::INT => $config->setValueInt($user, $new, $key, $config->getValueInt($user, $old, $key, 0, $lazy), $lazy, $flags),
					default => $config->setValueString($user, $new, $key, $config->getValueString($user, $old, $key, '', $lazy), $lazy, $flags),
				};
			}
		}
		return count($users);
	}

	private function copyAppConfig(): void {
		$old = self::OLD_APP;
		$new = Application::APP_ID;
		$config = $this->appConfig;
		foreach (array_diff($config->getKeys($old), self::SKIP, $config->getKeys($new)) as $key) {
			$lazy = $config->isLazy($old, $key);
			match ($config->getValueType($old, $key, $lazy)) {
				IAppConfig::VALUE_ARRAY => $config->setValueArray($new, $key, $config->getValueArray($old, $key, [], $lazy), $lazy),
				IAppConfig::VALUE_BOOL => $config->setValueBool($new, $key, $config->getValueBool($old, $key, false, $lazy), $lazy),
				IAppConfig::VALUE_INT => $config->setValueInt($new, $key, $config->getValueInt($old, $key, 0, $lazy), $lazy),
				default => $config->setValueString($new, $key, $config->getValueString($old, $key, '', $lazy), $lazy),
			};
		}
	}
}
