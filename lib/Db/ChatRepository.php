<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\MammouthAssistant\Db;

use OCA\MammouthAssistant\Service\AppException;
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
		$qb->select('id', 'title', 'model', 'updated_at')->from('mammouth_chats')
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->orderBy('updated_at', 'DESC')->addOrderBy('id', 'DESC')
			->setMaxResults(500);
		$result = $qb->executeQuery();
		$rows = $result->fetchAll();
		$result->closeCursor();
		return array_map(self::chatRow(...), $rows);
	}

	public function get(int $chatId, string $userId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id', 'title', 'model', 'updated_at')->from('mammouth_chats')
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
		$qb->insert('mammouth_chats')->values([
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
		$qb->update('mammouth_chats')
			->set('title', $qb->createNamedParameter(mb_substr($title, 0, 200)))
			->where($qb->expr()->eq('id', $qb->createNamedParameter($chatId, IQueryBuilder::PARAM_INT)));
		$qb->executeStatement();
	}

	public function touch(int $chatId, string $model): void {
		$qb = $this->db->getQueryBuilder();
		$qb->update('mammouth_chats')
			->set('model', $qb->createNamedParameter($model))
			->set('updated_at', $qb->createNamedParameter(time(), IQueryBuilder::PARAM_INT))
			->where($qb->expr()->eq('id', $qb->createNamedParameter($chatId, IQueryBuilder::PARAM_INT)));
		$qb->executeStatement();
	}

	public function delete(int $chatId): void {
		foreach (['mammouth_messages' => 'chat_id', 'mammouth_chats' => 'id'] as $table => $column) {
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
		$qb->select('*')->from('mammouth_messages')
			->where($qb->expr()->eq('chat_id', $qb->createNamedParameter($chatId, IQueryBuilder::PARAM_INT)))
			->orderBy('id', 'ASC');
		$result = $qb->executeQuery();
		$rows = $result->fetchAll();
		$result->closeCursor();
		return array_map(static fn (array $r): array => [
			'id' => (int)$r['id'],
			'role' => $r['role'],
			'content' => (string)$r['content'],
			'attachments' => json_decode((string)$r['attachments'], true) ?: [],
			'fileText' => (string)$r['file_text'],
			'model' => $r['model'],
			'cost' => $r['cost'] === null ? null : (float)$r['cost'],
			'finish' => $r['finish'],
			'createdAt' => (int)$r['created_at'],
		], $rows);
	}

	public function addMessage(
		int $chatId, string $role, string $content, array $attachments = [], string $fileText = '',
		?string $model = null, ?float $cost = null, ?string $finish = null,
	): int {
		$qb = $this->db->getQueryBuilder();
		$qb->insert('mammouth_messages')->values([
			'chat_id' => $qb->createNamedParameter($chatId, IQueryBuilder::PARAM_INT),
			'role' => $qb->createNamedParameter($role),
			'content' => $qb->createNamedParameter($content),
			'attachments' => $qb->createNamedParameter(json_encode($attachments, JSON_THROW_ON_ERROR)),
			'file_text' => $qb->createNamedParameter($fileText),
			'model' => $qb->createNamedParameter($model),
			'cost' => $qb->createNamedParameter($cost),
			'finish' => $qb->createNamedParameter($finish),
			'created_at' => $qb->createNamedParameter(time(), IQueryBuilder::PARAM_INT),
		]);
		$qb->executeStatement();
		return $qb->getLastInsertId();
	}

	public function deleteMessage(int $messageId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete('mammouth_messages')
			->where($qb->expr()->eq('id', $qb->createNamedParameter($messageId, IQueryBuilder::PARAM_INT)));
		$qb->executeStatement();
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
