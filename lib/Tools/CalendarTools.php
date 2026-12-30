<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\AiSidekick\Tools;

use OCA\AiSidekick\Service\AdminConfig;
use OCA\AiSidekick\Service\AppException;
use OCA\AiSidekick\Service\CalendarService;
use OCA\AiSidekick\Service\EventStore;
use OCP\Calendar\IManager;
use OCP\IL10N;

/** Termine in den Kalendern des Nutzers suchen, anlegen und ändern. */
class CalendarTools implements ActionSource {
	private const MAX_RESULTS = 100;

	public function __construct(
		private IManager $calendars,
		private CalendarService $service,
		private AdminConfig $admin,
		private IL10N $l,
	) {
	}

	public function getId(): string {
		return 'calendar';
	}

	public function getName(): string {
		return $this->l->t('Calendar');
	}

	public function isAvailable(string $userId): bool {
		return true;
	}

	public function getTools(string $userId): array {
		$tools = [new Tool(
			'calendar_search',
			'Lists the events in the calendars of the user within a period. Recurring events are included with each occurrence. Use it for questions about appointments, free time or dates.',
			['type' => 'object', 'properties' => [
				'from' => ['type' => 'string', 'description' => 'First day, YYYY-MM-DD'],
				'to' => ['type' => 'string', 'description' => 'Last day (inclusive), YYYY-MM-DD, at most one year after from'],
				'query' => ['type' => 'string', 'description' => 'Optional single keyword that must appear in the title, location, description or participants'],
			], 'required' => ['from', 'to']],
		)];
		if (!$this->admin->isOn('calendar')) {
			return $tools;
		}
		$details = [
			'title' => ['type' => 'string'],
			'start' => ['type' => 'string', 'description' => 'Local time of the user as YYYY-MM-DDTHH:MM, or YYYY-MM-DD for an all-day event'],
			'end' => ['type' => 'string', 'description' => 'Same format as start. For all-day events the last day (inclusive)'],
			'location' => ['type' => 'string'],
			'description' => ['type' => 'string'],
		];
		$tools[] = new Tool(
			'calendar_create',
			'Prepares a new event in a calendar of the user. One call per event. Recurring events and invitations are not possible. If the end is unknown, leave it out.',
			['type' => 'object', 'properties' => $details + [
				'calendar' => ['type' => 'string', 'description' => 'Name of the calendar, only if the user asks for a certain one'],
			], 'required' => ['title', 'start']],
			false,
		);
		$tools[] = new Tool(
			'calendar_update',
			'Prepares a change to an existing event. Look it up with calendar_search first. Pass only what should change. If only start is given, the duration stays the same. Recurring events and events with participants cannot be changed.',
			['type' => 'object', 'properties' => ['id' => ['type' => 'string', 'description' => 'id of the event from calendar_search']] + $details, 'required' => ['id']],
			false,
		);
		return $tools;
	}

	public function prepare(string $userId, string $tool, array $arguments, \DateTimeZone $zone): Proposal {
		return $tool === 'calendar_update'
			? $this->prepareUpdate($userId, $arguments, $zone)
			: $this->prepareCreate($userId, $arguments, $zone);
	}

	public function execute(string $userId, string $tool, array $data): array {
		if ($tool === 'calendar_update') {
			$this->service->update($userId, $data['id'], $data['etag'], $data['changes'], $data['zone']);
			return [];
		}
		$error = $this->service->add($userId, $data['calendar'], [$data['event']], $data['zone'])[0];
		if ($error !== null) {
			throw new AppException($error);
		}
		return [];
	}

	private function prepareCreate(string $userId, array $arguments, \DateTimeZone $zone): Proposal {
		$calendars = $this->service->writable($userId);
		if ($calendars === []) {
			throw new AppException('The user has no calendar to write to.');
		}
		$calendar = $calendars[0];
		$wanted = $this->text($arguments, 'calendar', 200);
		if ($wanted !== '') {
			$found = array_values(array_filter($calendars, static fn (array $c): bool => mb_strtolower($c['name']) === mb_strtolower($wanted)));
			$calendar = $found[0] ?? throw new AppException('There is no writable calendar with this name. Available: ' . implode(', ', array_column($calendars, 'name')));
		}
		[$start, $allDay] = $this->moment($arguments, 'start', $zone) ?? throw new AppException('start is missing.');
		$event = [
			'title' => $this->text($arguments, 'title', 255),
			'location' => $this->text($arguments, 'location', 500),
			'description' => $this->text($arguments, 'description', 5000),
		] + $this->times($start, $allDay, $this->moment($arguments, 'end', $zone), $allDay ? 0 : 3600);
		if ($event['title'] === '') {
			throw new AppException('title is missing.');
		}
		$this->service->check($event, $zone->getName());
		$fields = [Proposal::field($this->l->t('Title'), $event['title']), ...$this->timeFields($event, $zone)];
		foreach (['location' => $this->l->t('Location'), 'description' => $this->l->t('Description')] as $name => $label) {
			if ($event[$name] !== '') {
				$fields[] = Proposal::field($label, $event[$name]);
			}
		}
		$fields[] = Proposal::field($this->l->t('Calendar'), $calendar['name']);
		return new Proposal($this->l->t('Create event'), $event['title'] . ', ' . $event['start'], $fields,
			['calendar' => $calendar['uri'], 'event' => $event, 'zone' => $zone->getName()]);
	}

	private function prepareUpdate(string $userId, array $arguments, \DateTimeZone $zone): Proposal {
		$id = $this->text($arguments, 'id', 1000);
		$found = $this->service->read($userId, $id, $zone);
		$old = $found['event'];
		$new = $old;
		foreach (['title' => 255, 'location' => 500, 'description' => 5000] as $name => $max) {
			if (isset($arguments[$name])) {
				$new[$name] = $this->text($arguments, $name, $max);
			}
		}
		if ($new['title'] === '') {
			throw new AppException('title must not be empty.');
		}
		$start = $this->moment($arguments, 'start', $zone);
		$end = $this->moment($arguments, 'end', $zone);
		if ($start !== null || $end !== null) {
			$oldStart = new \DateTimeImmutable($old['start'], $zone);
			$oldEnd = new \DateTimeImmutable($old['end'], $zone);
			$allDay = $start[1] ?? $end[1];
			if ($start === null && $allDay !== $old['allDay']) {
				throw new AppException('Pass start as well when switching between all-day and timed.');
			}
			$same = $allDay === $old['allDay'];
			// Tage in Tagen rechnen, sonst fehlt über die Zeitumstellung hinweg eine Stunde.
			$length = !$same ? ($allDay ? 0 : 3600) : ($allDay ? (int)$oldStart->diff($oldEnd)->days : $oldEnd->getTimestamp() - $oldStart->getTimestamp());
			$new = $this->times($start[0] ?? $oldStart, $allDay, $end, $length) + $new;
		}
		$changes = array_filter($new, static fn (mixed $value, string $name): bool => $value !== $old[$name], ARRAY_FILTER_USE_BOTH);
		if ($changes === []) {
			throw new AppException('The event already has these details.');
		}
		$fields = [];
		if (isset($changes['title'])) {
			$fields[] = Proposal::field($this->l->t('Title'), $new['title'], $old['title']);
		} else {
			$fields[] = Proposal::field($this->l->t('Title'), $old['title']);
		}
		if (isset($changes['start']) || isset($changes['end']) || isset($changes['allDay'])) {
			$changes = ['start' => $new['start'], 'end' => $new['end'], 'allDay' => $new['allDay']] + $changes;
			$before = $this->timeFields($old, $zone);
			foreach ($this->timeFields($new, $zone) as $i => $field) {
				$fields[] = $field['value'] === $before[$i]['value'] ? $field : $field + ['before' => $before[$i]['value']];
			}
		} else {
			$fields[] = $this->timeFields($old, $zone)[0];
		}
		foreach (['location' => $this->l->t('Location'), 'description' => $this->l->t('Description')] as $name => $label) {
			if (isset($changes[$name])) {
				$fields[] = Proposal::field($label, $new[$name], $old[$name]);
			}
		}
		$fields[] = Proposal::field($this->l->t('Calendar'), $found['calendar']);
		$this->service->check($new, $zone->getName());
		return new Proposal($this->l->t('Change event'), $new['title'] . ', ' . $new['start'], $fields,
			['id' => $id, 'etag' => $found['etag'], 'changes' => $changes, 'zone' => $zone->getName()]);
	}

	/** Anfang, Ende und ganztägig in der Form, die CalendarService erwartet. $length in Sekunden, bei ganzen Tagen in Tagen. */
	private function times(\DateTimeImmutable $start, bool $allDay, ?array $end, int $length): array {
		if ($end !== null && $end[1] !== $allDay) {
			throw new AppException('start and end must have the same format.');
		}
		$stop = $end[0] ?? ($allDay ? $start->modify("+$length days") : $start->setTimestamp($start->getTimestamp() + $length));
		if ($allDay ? $stop < $start : $stop <= $start) {
			throw new AppException('end must be after start.');
		}
		$format = $allDay ? 'Y-m-d' : 'Y-m-d\TH:i';
		return ['allDay' => $allDay, 'start' => $start->format($format), 'end' => $stop->format($format)];
	}

	/** @return list<array> Anfang und Ende, ausgeschrieben in der Sprache des Nutzers */
	private function timeFields(array $event, \DateTimeZone $zone): array {
		$show = fn (string $value): string => $event['allDay']
			? (string)$this->l->l('date', new \DateTime($value, $zone), ['width' => 'full'])
			: (string)$this->l->l('datetime', new \DateTime($value, $zone), ['width' => 'full|short']);
		return [Proposal::field($this->l->t('Start'), $show($event['start'])), Proposal::field($this->l->t('End'), $show($event['end']))];
	}

	/** @return ?array{\DateTimeImmutable, bool} Zeitpunkt und ob es ein ganzer Tag ist */
	private function moment(array $arguments, string $name, \DateTimeZone $zone): ?array {
		$value = $this->text($arguments, $name, 40);
		if ($value === '') {
			return null;
		}
		if (preg_match('/^(\d{4}-\d\d-\d\d)(?:[T ](\d\d:\d\d)(?::\d\d)?)?$/', $value, $m) !== 1) {
			throw new AppException($name . ' must be a local time as YYYY-MM-DDTHH:MM without a time zone, or YYYY-MM-DD.');
		}
		$allDay = !isset($m[2]);
		$date = \DateTimeImmutable::createFromFormat($allDay ? '!Y-m-d' : '!Y-m-d H:i', $m[1] . ($allDay ? '' : ' ' . $m[2]), $zone);
		if ($date === false || \DateTimeImmutable::getLastErrors() !== false) {
			throw new AppException($name . ' is not a valid date.');
		}
		return [$date, $allDay];
	}

	private function text(array $arguments, string $name, int $max): string {
		$value = $arguments[$name] ?? '';
		if (!is_string($value) || mb_strlen(trim($value)) > $max) {
			throw new AppException($name . ' must be a text of at most ' . $max . ' characters.');
		}
		return trim($value);
	}

	public function describe(string $tool, array $arguments): string {
		$text = static fn (string $name): string => is_string($arguments[$name] ?? null) ? $arguments[$name] : '';
		$days = $text('from') === $text('to') ? $text('from') : $text('from') . ' – ' . $text('to');
		return trim($days . ' ' . $text('query'));
	}

	public function call(string $userId, string $tool, array $arguments, \DateTimeZone $zone): array {
		$from = $this->day($arguments['from'] ?? null, $zone);
		$to = $this->day($arguments['to'] ?? null, $zone);
		if ($from === null || $to === null || $to < $from) {
			throw new AppException('Use from and to as YYYY-MM-DD, with to not before from.');
		}
		if ($from->modify('+1 year') < $to) {
			throw new AppException('The period must not be longer than one year.');
		}
		$end = $to->modify('+1 day');
		$principal = 'principals/users/' . $userId;
		$names = [];
		$editable = [];
		foreach ($this->calendars->getCalendarsForPrincipal($principal) as $calendar) {
			$names[$calendar->getKey()] = $calendar->getDisplayName() ?? $calendar->getUri();
			$editable[$calendar->getKey()] = EventStore::canUpdate($calendar) ? $calendar->getUri() : null;
		}
		$query = $this->calendars->newQuery($principal);
		$query->addType('VEVENT');
		$query->setTimerangeStart($from);
		$query->setTimerangeEnd($end);
		$pattern = is_string($arguments['query'] ?? null) ? mb_substr(trim($arguments['query']), 0, 200) : '';
		if ($pattern !== '') {
			$query->setSearchPattern($pattern);
			foreach (['SUMMARY', 'LOCATION', 'DESCRIPTION', 'ATTENDEE'] as $property) {
				$query->addSearchProperty($property);
			}
		}

		$events = [];
		foreach ($this->calendars->searchForPrincipal($query) as $entry) {
			foreach ($entry['objects'] as $object) {
				$event = $this->event($object, $zone);
				if ($event !== null && $event['until'] > $from && $event['since'] < $end) {
					$event['data']['calendar'] = $names[$entry['calendar-key']] ?? '';
					if (isset($editable[$entry['calendar-key']], $entry['uri'])) {
						$event['data']['id'] = $editable[$entry['calendar-key']] . '/' . $entry['uri'];
					}
					$events[] = $event;
				}
			}
		}
		usort($events, static fn (array $a, array $b): int => $a['since'] <=> $b['since']);
		$list = array_column(array_slice($events, 0, self::MAX_RESULTS), 'data');
		return ['timezone' => $zone->getName(), 'events' => $list]
			+ (count($events) > self::MAX_RESULTS ? ['note' => 'Only the first ' . self::MAX_RESULTS . ' events are listed. Use a shorter period.'] : []);
	}

	/** @return ?array{since:\DateTimeImmutable, until:\DateTimeImmutable, data:array} */
	private function event(array $object, \DateTimeZone $zone): ?array {
		$start = $object['DTSTART'][0] ?? null;
		if (!$start instanceof \DateTimeInterface || strtoupper(self::value($object, 'STATUS')) === 'CANCELLED') {
			return null;
		}
		$allDay = strtoupper((string)($object['DTSTART'][1]['VALUE'] ?? '')) === 'DATE';
		$local = static fn (\DateTimeInterface $date): \DateTimeImmutable => $allDay
			// Ein ganzer Tag gilt in jeder Zeitzone, er darf nicht verschoben werden.
			? new \DateTimeImmutable($date->format('Y-m-d'), $zone)
			: \DateTimeImmutable::createFromInterface($date)->setTimezone($zone);
		$since = $local($start);
		$stop = $object['DTEND'][0] ?? null;
		$duration = self::value($object, 'DURATION');
		if ($stop instanceof \DateTimeInterface) {
			$until = $local($stop);
		} elseif (preg_match('/^P[\dWDTHMS]+$/', $duration) === 1) {
			$until = $since->add(new \DateInterval($duration));
		} else {
			$until = $allDay ? $since->modify('+1 day') : $since;
		}
		if ($until <= $since) {
			$until = $since->modify('+1 second');
		}
		$format = $allDay ? 'Y-m-d' : 'Y-m-d H:i';
		$people = [];
		foreach ($object['ATTENDEE'] ?? [] as $attendee) {
			$people[] = (string)($attendee[1]['CN'] ?? preg_replace('/^mailto:/i', '', (string)$attendee[0]));
		}
		return ['since' => $since, 'until' => $until, 'data' => array_filter([
			'title' => self::value($object, 'SUMMARY'),
			'weekday' => $since->format('l'),
			'start' => $since->format($format),
			// Im Kalender ist das Ende ganztägiger Termine der Tag danach.
			'end' => ($allDay ? $until->modify('-1 day') : $until)->format($format),
			'all_day' => $allDay,
			'location' => mb_substr(self::value($object, 'LOCATION'), 0, 300),
			'description' => mb_substr(self::value($object, 'DESCRIPTION'), 0, 500),
			'participants' => array_slice($people, 0, 30),
		])];
	}

	private static function value(array $object, string $name): string {
		$value = $object[$name][0] ?? '';
		return is_string($value) ? $value : '';
	}

	private function day(mixed $value, \DateTimeZone $zone): ?\DateTimeImmutable {
		$date = is_string($value) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $value, $zone) : false;
		return $date === false || \DateTimeImmutable::getLastErrors() !== false ? null : $date;
	}
}
