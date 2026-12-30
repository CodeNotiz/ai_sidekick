<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\AiSidekick\Db;

use OCA\AiSidekick\Service\AppException;
use OCP\AppFramework\Http;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\IL10N;

/**
 * Zugriff auf Chats und Nachrichten. Jeder Zugriff auf einen Chat läuft über
 * die Benutzerkennung, damit niemand fremde Verläufe lesen kann.
 */
class ChatRepository {
	public function __construct(
		private IDBConnection $db,
		private IL10N $l,
	) {
	}

	public function listForUser(string $userId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id', 'title', 'model', 'updated_at')->from('ai_sidekick_chats')
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->orderBy('updated_at', 'DESC')->addOrderBy('id', 'DESC')
			->setMaxResults(500);
		$result = $qb->executeQuery();
		$rows = $result->fetchAll();
		$result->closeCursor();
		return array_map(self::chatRow(...), $rows);
	}

	/**
	 * Jedes Wort muss im Titel oder in derselben Nachricht vorkommen. Der Text
	 * angehängter Dateien wird nicht durchsucht.
	 *
	 * @return list<array> Chats mit Textausschnitt und der Nummer der gefundenen Nachricht
	 */
	public function search(string $userId, string $term, int $limit = 50, int $offset = 0): array {
		$words = array_slice(preg_split('/\s+/u', mb_substr($term, 0, 200), -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, 10);
		if ($words === []) {
			return [];
		}
		$qb = $this->db->getQueryBuilder();
		$qb->select('c.id', 'c.title', 'c.model', 'c.updated_at')
			->selectAlias($qb->func()->min('m.id'), 'message_id')
			->from('ai_sidekick_chats', 'c')
			->leftJoin('c', 'ai_sidekick_messages', 'm', $qb->expr()->eq('m.chat_id', 'c.id'))
			->where($qb->expr()->eq('c.user_id', $qb->createNamedParameter($userId)))
			->groupBy('c.id', 'c.title', 'c.model', 'c.updated_at')
			->orderBy('c.updated_at', 'DESC')->addOrderBy('c.id', 'DESC')
			->setMaxResults($limit)->setFirstResult($offset);
		foreach ($words as $word) {
			$pattern = $qb->createNamedParameter('%' . $this->db->escapeLikeParameter($word) . '%');
			$qb->andWhere($qb->expr()->orX($qb->expr()->iLike('c.title', $pattern), $qb->expr()->iLike('m.content', $pattern)));
		}
		$result = $qb->executeQuery();
		$rows = $result->fetchAll();
		$result->closeCursor();
		$texts = $this->contents(array_map(intval(...), array_filter(array_column($rows, 'message_id'))));

		return array_map(static function (array $row) use ($texts, $words): array {
			$snippet = self::snippet($texts[(int)$row['message_id']] ?? '', $words);
			return self::chatRow($row) + ['snippet' => $snippet, 'messageId' => $snippet === '' ? 0 : (int)$row['message_id']];
		}, $rows);
	}

	/** @return array<int, string> Nummer => Text */
	private function contents(array $messageIds): array {
		if ($messageIds === []) {
			return [];
		}
		$qb = $this->db->getQueryBuilder();
		$qb->select('id', 'content')->from('ai_sidekick_messages')
			->where($qb->expr()->in('id', $qb->createNamedParameter($messageIds, IQueryBuilder::PARAM_INT_ARRAY)));
		$result = $qb->executeQuery();
		$texts = [];
		while ($row = $result->fetch()) {
			$texts[(int)$row['id']] = (string)$row['content'];
		}
		$result->closeCursor();
		return $texts;
	}

	/** Leer, wenn keines der Wörter im Text steht, der Treffer also nur im Titel liegt. */
	private static function snippet(string $text, array $words): string {
		$text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');
		foreach ($words as $word) {
			$at = mb_stripos($text, $word);
			if ($at !== false) {
				$from = max(0, $at - 30);
				return ($from > 0 ? '…' : '') . mb_substr($text, $from, 120) . (mb_strlen($text) > $from + 120 ? '…' : '');
			}
		}
		return '';
	}

	public function get(int $chatId, string $userId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id', 'title', 'model', 'updated_at')->from('ai_sidekick_chats')
			->where($qb->expr()->eq('id', $qb->createNamedParameter($chatId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)));
		$result = $qb->executeQuery();
		$row = $result->fetch();
		$result->closeCursor();
		if ($row === false) {
			throw new AppException($this->l->t('Not found.'), Http::STATUS_NOT_FOUND);
		}
		return self::chatRow($row);
	}

	public function create(string $userId, string $title, string $model): int {
		$qb = $this->db->getQueryBuilder();
		$qb->insert('ai_sidekick_chats')->values([
			'user_id' => $qb->createNamedParameter($userId),
			'title' => $qb->createNamedParameter(mb_substr($title, 0, 200)),
			'model' => $qb->createNamedParameter($model),
			'updated_at' => $qb->createNamedParameter(time(), IQueryBuilder::PARAM_INT),
		]);
		$qb->executeStatement();
		return $qb->getLastInsertId();
	}

	public function rename(int $chatId, string $title): void {
		$qb = $this->db->getQueryBuilder();
		$qb->update('ai_sidekick_chats')
			->set('title', $qb->createNamedParameter(mb_substr($title, 0, 200)))
			->where($qb->expr()->eq('id', $qb->createNamedParameter($chatId, IQueryBuilder::PARAM_INT)));
		$qb->executeStatement();
	}

	public function touch(int $chatId, string $model): void {
		$qb = $this->db->getQueryBuilder();
		$qb->update('ai_sidekick_chats')
			->set('model', $qb->createNamedParameter($model))
			->set('updated_at', $qb->createNamedParameter(time(), IQueryBuilder::PARAM_INT))
			->where($qb->expr()->eq('id', $qb->createNamedParameter($chatId, IQueryBuilder::PARAM_INT)));
		$qb->executeStatement();
	}

	public function delete(int $chatId): void {
		foreach (['ai_sidekick_actions' => 'chat_id', 'ai_sidekick_messages' => 'chat_id', 'ai_sidekick_chats' => 'id'] as $table => $column) {
			$qb = $this->db->getQueryBuilder();
			$qb->delete($table)
				->where($qb->expr()->eq($column, $qb->createNamedParameter($chatId, IQueryBuilder::PARAM_INT)));
			$qb->executeStatement();
		}
	}

	public function deleteAllForUser(string $userId): void {
		// listForUser ist begrenzt, deshalb wiederholen, bis nichts mehr übrig ist.
		while (($chats = $this->listForUser($userId)) !== []) {
			foreach ($chats as $chat) {
				$this->delete($chat['id']);
			}
		}
	}

	/** Alle Nachrichten eines Chats, inklusive Dateitext. */
	public function messages(int $chatId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from('ai_sidekick_messages')
			->where($qb->expr()->eq('chat_id', $qb->createNamedParameter($chatId, IQueryBuilder::PARAM_INT)))
			->orderBy('id', 'ASC');
		$result = $qb->executeQuery();
		$rows = $result->fetchAll();
		$result->closeCursor();
		$actions = $this->actions($chatId);
		return array_map(static fn (array $r): array => [
			'id' => (int)$r['id'],
			'role' => $r['role'],
			'content' => (string)$r['content'],
			'attachments' => json_decode((string)$r['attachments'], true) ?: [],
			'fileText' => (string)$r['file_text'],
			'model' => $r['model'],
			'cost' => $r['cost'] === null ? null : (float)$r['cost'],
			'finish' => $r['finish'],
			'steps' => json_decode((string)($r['steps'] ?? ''), true) ?: [],
			'actions' => $actions[(int)$r['id']] ?? [],
			'createdAt' => (int)$r['created_at'],
		], $rows);
	}

	public function addMessage(
		int $chatId, string $role, string $content, array $attachments = [], string $fileText = '',
		?string $model = null, ?float $cost = null, ?string $finish = null, array $steps = [],
	): int {
		$qb = $this->db->getQueryBuilder();
		$qb->insert('ai_sidekick_messages')->values([
			'chat_id' => $qb->createNamedParameter($chatId, IQueryBuilder::PARAM_INT),
			'role' => $qb->createNamedParameter($role),
			'content' => $qb->createNamedParameter($content),
			'attachments' => $qb->createNamedParameter(json_encode($attachments, JSON_THROW_ON_ERROR)),
			'file_text' => $qb->createNamedParameter($fileText),
			'model' => $qb->createNamedParameter($model),
			'cost' => $qb->createNamedParameter($cost),
			'finish' => $qb->createNamedParameter($finish),
			'steps' => $qb->createNamedParameter($steps === [] ? null : json_encode($steps, JSON_THROW_ON_ERROR)),
			'created_at' => $qb->createNamedParameter(time(), IQueryBuilder::PARAM_INT),
		]);
		$qb->executeStatement();
		return $qb->getLastInsertId();
	}

	public function deleteMessage(int $messageId): void {
		foreach (['ai_sidekick_actions' => 'message_id', 'ai_sidekick_messages' => 'id'] as $table => $column) {
			$qb = $this->db->getQueryBuilder();
			$qb->delete($table)
				->where($qb->expr()->eq($column, $qb->createNamedParameter($messageId, IQueryBuilder::PARAM_INT)));
			$qb->executeStatement();
		}
	}

	/** @return array die gespeicherte Änderung für die Oberfläche */
	public function addAction(int $chatId, int $messageId, string $tool, array $data, array $view): array {
		$qb = $this->db->getQueryBuilder();
		$qb->insert('ai_sidekick_actions')->values([
			'chat_id' => $qb->createNamedParameter($chatId, IQueryBuilder::PARAM_INT),
			'message_id' => $qb->createNamedParameter($messageId, IQueryBuilder::PARAM_INT),
			'tool' => $qb->createNamedParameter($tool),
			'state' => $qb->createNamedParameter('pending'),
			'data' => $qb->createNamedParameter(json_encode($data, JSON_THROW_ON_ERROR)),
			'view' => $qb->createNamedParameter(json_encode($view, JSON_THROW_ON_ERROR)),
		]);
		$qb->executeStatement();
		return ['id' => $qb->getLastInsertId(), 'state' => 'pending'] + $view;
	}

	/** @return array<int, list<array>> Änderungen nach Nachricht */
	private function actions(int $chatId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id', 'message_id', 'state', 'view')->from('ai_sidekick_actions')
			->where($qb->expr()->eq('chat_id', $qb->createNamedParameter($chatId, IQueryBuilder::PARAM_INT)))
			->orderBy('id', 'ASC');
		$result = $qb->executeQuery();
		$found = [];
		while ($row = $result->fetch()) {
			$found[(int)$row['message_id']][] = ['id' => (int)$row['id'], 'state' => $row['state']] + json_decode((string)$row['view'], true);
		}
		$result->closeCursor();
		return $found;
	}

	/** @return array{tool:string, state:string, data:array, view:array} */
	public function action(int $actionId, string $userId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('a.tool', 'a.state', 'a.data', 'a.view')->from('ai_sidekick_actions', 'a')
			->innerJoin('a', 'ai_sidekick_chats', 'c', $qb->expr()->eq('c.id', 'a.chat_id'))
			->where($qb->expr()->eq('a.id', $qb->createNamedParameter($actionId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('c.user_id', $qb->createNamedParameter($userId)));
		$result = $qb->executeQuery();
		$row = $result->fetch();
		$result->closeCursor();
		if ($row === false) {
			throw new AppException($this->l->t('Not found.'), Http::STATUS_NOT_FOUND);
		}
		return ['tool' => $row['tool'], 'state' => $row['state'], 'data' => json_decode((string)$row['data'], true) ?? [], 'view' => json_decode((string)$row['view'], true) ?? []];
	}

	/**
	 * Zustand in einem Schritt wechseln, damit ein doppelter Klick nichts doppelt ausführt.
	 *
	 * @return bool false, wenn die Änderung nicht mehr im Zustand $from ist
	 */
	public function moveAction(int $actionId, string $from, string $to, ?array $view = null): bool {
		$qb = $this->db->getQueryBuilder();
		$qb->update('ai_sidekick_actions')
			->set('state', $qb->createNamedParameter($to))
			->where($qb->expr()->eq('id', $qb->createNamedParameter($actionId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('state', $qb->createNamedParameter($from)));
		if ($view !== null) {
			$qb->set('view', $qb->createNamedParameter(json_encode($view, JSON_THROW_ON_ERROR)));
		}
		return $qb->executeStatement() === 1;
	}

	private static function chatRow(array $r): array {
		return [
			'id' => (int)$r['id'],
			'title' => (string)$r['title'],
			'model' => (string)$r['model'],
			'updatedAt' => (int)$r['updated_at'],
		];
	}
}
