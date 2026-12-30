<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\AiSidekick\Tools;

use OCA\AiSidekick\Service\AppException;
use OCP\Constants;
use OCP\Contacts\IManager;
use OCP\IAddressBook;
use OCP\IL10N;

/** Kontakte in den Adressbüchern des Nutzers suchen und neue anlegen. */
class ContactTools implements ActionSource {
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
		), new Tool(
			'contacts_create',
			'Prepares a new contact in the address book of the user. Search first whether the contact already exists. Existing contacts cannot be changed. Pass only details you know.',
			['type' => 'object', 'properties' => [
				'first_name' => ['type' => 'string'],
				'last_name' => ['type' => 'string'],
				'company' => ['type' => 'string'],
				'emails' => ['type' => 'array', 'items' => ['type' => 'string']],
				'phones' => ['type' => 'array', 'items' => ['type' => 'string']],
				'street' => ['type' => 'string', 'description' => 'Street and house number'],
				'postal_code' => ['type' => 'string'],
				'city' => ['type' => 'string'],
				'country' => ['type' => 'string'],
				'birthday' => ['type' => 'string', 'description' => 'YYYY-MM-DD'],
				'note' => ['type' => 'string'],
			], 'required' => []],
			false,
		)];
	}

	public function prepare(string $userId, string $tool, array $arguments, \DateTimeZone $zone): Proposal {
		$text = static function (string $name, int $max = 200) use ($arguments): string {
			$value = $arguments[$name] ?? '';
			if (!is_string($value) || mb_strlen(trim($value)) > $max) {
				throw new AppException($name . ' must be a text of at most ' . $max . ' characters.');
			}
			return trim($value);
		};
		$list = static function (string $name) use ($arguments): array {
			$values = $arguments[$name] ?? [];
			$values = is_string($values) ? [$values] : $values;
			if (!is_array($values) || count($values) > 10) {
				throw new AppException($name . ' must be a list of at most 10 texts.');
			}
			return array_values(array_filter(array_map(static fn (mixed $v): string => is_string($v) ? mb_substr(trim($v), 0, 200) : '', $values)));
		};
		$first = $text('first_name');
		$last = $text('last_name');
		$company = $text('company');
		$name = trim($first . ' ' . $last) ?: $company;
		if ($name === '') {
			throw new AppException('A name or company is required.');
		}
		$emails = $list('emails');
		foreach ($emails as $email) {
			if (filter_var($email, FILTER_VALIDATE_EMAIL, FILTER_FLAG_EMAIL_UNICODE) === false) {
				throw new AppException('This is not a valid email address: ' . $email);
			}
		}
		$phones = $list('phones');
		foreach ($phones as $phone) {
			if (preg_match('/\d/', $phone) !== 1) {
				throw new AppException('This is not a phone number: ' . $phone);
			}
		}
		$birthday = $text('birthday', 10);
		if ($birthday !== '') {
			$date = \DateTimeImmutable::createFromFormat('!Y-m-d', $birthday);
			if ($date === false || \DateTimeImmutable::getLastErrors() !== false) {
				throw new AppException('birthday must be YYYY-MM-DD.');
			}
		}
		$address = [$text('street'), $text('city'), $text('postal_code'), $text('country')];
		$note = $text('note', 2000);
		$this->book(); // schon hier melden, wenn es kein Adressbuch gibt

		$fields = [Proposal::field($this->l->t('Name'), $name)];
		foreach ([
			$this->l->t('Company') => $company === $name ? '' : $company,
			$this->l->t('Email') => implode("\n", $emails),
			$this->l->t('Phone') => implode("\n", $phones),
			$this->l->t('Address') => implode("\n", array_filter([$address[0], trim($address[2] . ' ' . $address[1]), $address[3]])),
			$this->l->t('Birthday') => $birthday === '' ? '' : (string)$this->l->l('date', new \DateTime($birthday), ['width' => 'long']),
			$this->l->t('Description') => $note,
		] as $label => $value) {
			if ($value !== '') {
				$fields[] = Proposal::field($label, $value);
			}
		}
		return new Proposal($this->l->t('Create contact'), $name, $fields, [
			'name' => $name, 'first' => $first, 'last' => $last, 'company' => $company, 'emails' => $emails,
			'phones' => $phones, 'address' => $address, 'birthday' => $birthday, 'note' => $note,
		]);
	}

	public function execute(string $userId, string $tool, array $data): array {
		[$street, $city, $code, $country] = $data['address'];
		$card = array_filter([
			'FN' => $data['name'],
			// Als Liste der Bestandteile, sonst würde ein Semikolon im Namen das Feld teilen.
			'N' => $data['first'] . $data['last'] === '' ? null : [['value' => [$data['last'], $data['first'], '', '', '']]],
			'ORG' => $data['company'],
			'EMAIL' => $data['emails'],
			'TEL' => $data['phones'],
			// createOrUpdate() trennt Anschriften immer am Semikolon.
			'ADR' => implode('', $data['address']) === '' ? null : [['type' => 'HOME', 'value' => implode(';', ['', '', ...array_map(static fn (string $part): string => str_replace([';', '\\'], [',', '/'], $part), [$street, $city, '', $code, $country])])]],
			'BDAY' => str_replace('-', '', $data['birthday']),
			'NOTE' => $data['note'],
		]);
		$this->book()->createOrUpdate($card);
		return [];
	}

	/** Das eigene Adressbuch, Geteiltes und das Nutzerverzeichnis bleiben außen vor. */
	private function book(): IAddressBook {
		$own = array_filter($this->contacts->getUserAddressBooks(), static fn (IAddressBook $book): bool => !$book->isShared()
			&& !$book->isSystemAddressBook()
			&& ($book->getPermissions() & Constants::PERMISSION_CREATE) !== 0);
		usort($own, static fn (IAddressBook $a, IAddressBook $b): int => ($b->getUri() === 'contacts') <=> ($a->getUri() === 'contacts'));
		return $own[0] ?? throw new AppException('The user has no address book to write to.');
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
