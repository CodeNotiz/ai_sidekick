<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\MammouthAssistant\Tools;

/**
 * Eine Quelle von Werkzeugen, die der Nutzer im Chat an- und abwählen kann.
 *
 * Ein MCP-Server wäre eine weitere Quelle: getTools() liefert seine Werkzeugliste,
 * call() reicht den Aufruf weiter.
 */
interface ToolSource {
	public function getId(): string;

	/** Übersetzter Name für die Oberfläche */
	public function getName(): string;

	public function isAvailable(string $userId): bool;

	/** @return list<Tool> */
	public function getTools(string $userId): array;

	/** Kurze Angabe für die Anzeige im Chat, zum Beispiel der Suchbegriff */
	public function describe(string $tool, array $arguments): string;

	/**
	 * @return array Ergebnis für das Modell, wird als JSON übergeben
	 * @throws \OCA\MammouthAssistant\Service\AppException
	 */
	public function call(string $userId, string $tool, array $arguments, \DateTimeZone $zone): array;
}
