<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\AiSidekick\Service;

use OCA\DAV\CalDAV\CalDavBackend;
use OCP\Calendar\ICalendar;
use OCP\Calendar\ICalendarIsEnabled;
use OCP\Calendar\ICalendarIsShared;
use OCP\Calendar\ICalendarIsWritable;
use OCP\Calendar\IManager;
use OCP\Constants;
use OCP\Server;
use Sabre\VObject\Component\VCalendar;
use Sabre\VObject\Component\VEvent;
use Sabre\VObject\Reader;

/**
 * Einzelne Termine lesen und überschreiben.
 *
 * Über die öffentlichen Schnittstellen kann Nextcloud 35 Termine nur anlegen. Deshalb greift
 * allein diese Klasse auf den Kalenderspeicher der mitgelieferten App „dav“ zu. Der Speicher
 * prüft keine Rechte, das geschieht hier.
 */
class EventStore {
	public function __construct(
		private IManager $calendars,
	) {
	}

	/**
	 * @param string $id „Kalender/Termin“ aus der Kalendersuche
	 * @return array{calendar:string, etag:string, object:VCalendar, event:VEvent}
	 * @throws AppException für das Modell
	 */
	public function read(string $userId, string $id): array {
		[$calendar, $uri] = $this->locate($userId, $id);
		$row = $this->backend()->getCalendarObject((int)$calendar->getKey(), $uri);
		if ($row === null || ($row['{http://nextcloud.com/ns}deleted-at'] ?? null) !== null) {
			throw new AppException('There is no event with this id. Use the id from calendar_search.');
		}
		// Vertrauliche Termine in geteilten Kalendern zeigt Nextcloud nicht oder nur ohne Einzelheiten.
		if ($calendar instanceof ICalendarIsShared && $calendar->isShared() && (int)($row['classification'] ?? 0) !== CalDavBackend::CLASSIFICATION_PUBLIC) {
			throw new AppException('This event is confidential and cannot be changed.');
		}
		$object = Reader::read($row['calendardata']);
		$events = $object instanceof VCalendar ? $object->select('VEVENT') : [];
		if (count($events) !== 1 || isset($events[0]->RRULE) || isset($events[0]->RDATE) || isset($events[0]->{'RECURRENCE-ID'})) {
			throw new AppException('Recurring events cannot be changed here. The user can change it in the calendar app.');
		}
		// Sonst wüssten die Teilnehmer nichts von der Änderung, denn die App verschickt nichts.
		if (isset($events[0]->ATTENDEE)) {
			throw new AppException('Events with participants cannot be changed here. The user can change it in the calendar app.');
		}
		return ['calendar' => $calendar->getDisplayName() ?? $calendar->getUri(), 'etag' => (string)$row['etag'], 'object' => $object, 'event' => $events[0]];
	}

	public function write(string $userId, string $id, VCalendar $object): void {
		[$calendar, $uri] = $this->locate($userId, $id);
		$this->backend()->updateCalendarObject((int)$calendar->getKey(), $uri, $object->serialize());
	}

	/** @return array{ICalendar, string} */
	private function locate(string $userId, string $id): array {
		[$calendarUri, $uri] = explode('/', $id, 2) + [1 => ''];
		foreach ($uri === '' ? [] : $this->calendars->getCalendarsForPrincipal('principals/users/' . $userId, [$calendarUri]) as $calendar) {
			if ($calendar->getUri() === $calendarUri && self::canUpdate($calendar)) {
				return [$calendar, $uri];
			}
		}
		throw new AppException('There is no event with this id in a calendar the user can write to.');
	}

	public static function canUpdate(ICalendar $calendar): bool {
		// Nur Kalender aus „dav“ liegen in dessen Speicher, andere Apps können eigene anbieten.
		return $calendar instanceof \OCA\DAV\CalDAV\CalendarImpl
			&& !$calendar->isDeleted()
			&& ($calendar->getPermissions() & Constants::PERMISSION_UPDATE) !== 0
			&& (!$calendar instanceof ICalendarIsWritable || $calendar->isWritable())
			&& (!$calendar instanceof ICalendarIsEnabled || $calendar->isEnabled());
	}

	private function backend(): CalDavBackend {
		return Server::get(CalDavBackend::class);
	}
}
