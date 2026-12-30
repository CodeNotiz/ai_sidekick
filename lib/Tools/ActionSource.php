<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\AiSidekick\Tools;

/**
 * Eine Quelle, deren Werkzeuge auch etwas ändern können. Das Modell bereitet die
 * Änderung nur vor, ausgeführt wird sie erst nach der Bestätigung durch den Nutzer.
 */
interface ActionSource extends ToolSource {
	/**
	 * Prüft die Angaben und ändert nichts.
	 *
	 * @throws \OCA\AiSidekick\Service\AppException geht als Fehler an das Modell
	 */
	public function prepare(string $userId, string $tool, array $arguments, \DateTimeZone $zone): Proposal;

	/**
	 * @param array $data die Angaben aus prepare()
	 * @return array{fileId?:int, path?:string} Ergebnis für die Anzeige
	 * @throws \OCA\AiSidekick\Service\AppException geht als Fehler an den Nutzer, er kann es erneut versuchen
	 */
	public function execute(string $userId, string $tool, array $data): array;
}
