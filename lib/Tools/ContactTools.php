<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\MammouthAssistant\Tools;

use OCA\MammouthAssistant\Service\AppException;
use OCP\Contacts\IManager;
use OCP\IL10N;

/** Kontakte in den Adressbüchern des Nutzers suchen. */
class ContactTools implements ToolSource {
	private const MAX_RESULTS = 30;

	public function __construct(
		private IManager $contacts,
		private IL10N $l,
	) {
	}

	public function getId(): string {
		return 'contacts';
	}

	public function getName(): string {
		return $this->l->t('Contacts');
	}

	public function isAvailable(string $userId): bool {
		return $this->contacts->isEnabled();
	}

	public function getTools(string $userId): array {
		return [new Tool(
			'contacts_search',
			'Searches the address books of the user by name, company, email address, phone number or place and returns the contact details.',
			['type' => 'object', 'properties' => [
				'query' => ['type' => 'string', 'description' => 'One name or keyword, for example a last name'],
			], 'required' => ['query']],
		)];
	}

	public function describe(string $tool, array $arguments): string {
		return is_string($arguments['query'] ?? null) ? trim($arguments['query']) : '';
	}

	public function call(string $userId, string $tool, array $arguments, \DateTimeZone $zone): array {
		$query = mb_substr($this->describe($tool, $arguments), 0, 200);
		if ($query === '') {
			throw new AppException('The query must not be empty.');
		}
		// Das Verzeichnis aller Nextcloud-Nutzer bleibt außen vor, es zählen nur eigene und geteilte Adressbücher.
		$found = $this->contacts->search($query, ['FN', 'N', 'NICKNAME', 'ORG', 'EMAIL', 'TEL', 'ADR', 'CATEGORIES'], [
			'enumeration' => false,
			'fullmatch' => false,
			'limit' => self::MAX_RESULTS + 1,
		]);
		$list = [];
		foreach ($found as $card) {
			if (($card['isLocalSystemBook'] ?? false) === true) {
				continue;
			}
			$list[] = array_filter([
				'name' => self::text($card['FN'] ?? ''),
				'nickname' => self::text($card['NICKNAME'] ?? ''),
				'company' => self::text($card['ORG'] ?? ''),
				'job_title' => self::text($card['TITLE'] ?? ''),
				'emails' => self::texts($card['EMAIL'] ?? []),
				'phones' => self::texts($card['TEL'] ?? []),
				'addresses' => self::texts($card['ADR'] ?? []),
				'birthday' => self::text($card['BDAY'] ?? ''),
				'websites' => self::texts($card['URL'] ?? []),
				'note' => self::text($card['NOTE'] ?? ''),
			]);
		}
		return ['contacts' => array_slice($list, 0, self::MAX_RESULTS)]
			+ (count($list) > self::MAX_RESULTS ? ['note' => 'There are more results. Use a more specific query.'] : []);
	}

	/** @return list<string> */
	private static function texts(mixed $values): array {
		return array_slice(array_values(array_filter(array_map(self::text(...), is_array($values) ? $values : [$values]))), 0, 10);
	}

	/** Bestandteile wie bei Anschriften und Firmen sind durch Semikolon getrennt. */
	private static function text(mixed $value): string {
		if (is_array($value)) {
			$value = $value['value'] ?? implode(', ', array_filter($value, is_string(...)));
		}
		if (!is_string($value)) {
			return '';
		}
		$parts = array_filter(array_map(trim(...), explode(';', $value)), static fn (string $part): bool => $part !== '');
		return mb_substr(implode(', ', $parts), 0, 500);
	}
}
