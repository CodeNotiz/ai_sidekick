<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\MammouthAssistant\Tools;

use OCA\MammouthAssistant\Service\AppException;
use OCP\Calendar\IManager;
use OCP\IL10N;

/** Termine in den Kalendern des Nutzers suchen. */
class CalendarTools implements ToolSource {
	private const MAX_RESULTS = 100;

	public function __construct(
		private IManager $calendars,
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
		return [new Tool(
			'calendar_search',
			'Lists the events in the calendars of the user within a period. Recurring events are included with each occurrence. Use it for questions about appointments, free time or dates.',
			['type' => 'object', 'properties' => [
				'from' => ['type' => 'string', 'description' => 'First day, YYYY-MM-DD'],
				'to' => ['type' => 'string', 'description' => 'Last day (inclusive), YYYY-MM-DD, at most one year after from'],
				'query' => ['type' => 'string', 'description' => 'Optional single keyword that must appear in the title, location, description or participants'],
			], 'required' => ['from', 'to']],
		)];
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
		foreach ($this->calendars->getCalendarsForPrincipal($principal) as $calendar) {
			$names[$calendar->getKey()] = $calendar->getDisplayName() ?? $calendar->getUri();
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
