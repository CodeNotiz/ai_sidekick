<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\AiSidekick\Tools;

/** Eine geprüfte, aber noch nicht ausgeführte Änderung. */
class Proposal {
	/**
	 * @param string $title Überschrift der Karte im Chat
	 * @param string $summary kurze Angabe, zum Beispiel der Titel des Termins
	 * @param list<array{label:string, value:string, before?:string}> $fields alles, was geschrieben wird
	 * @param array $data Angaben für das Ausführen, müssen zu den Feldern passen
	 */
	public function __construct(
		public readonly string $title,
		public readonly string $summary,
		public readonly array $fields,
		public readonly array $data,
	) {
	}

	/** @return array{label:string, value:string} */
	public static function field(string $label, string $value, ?string $before = null): array {
		return ['label' => $label, 'value' => $value] + ($before === null ? [] : ['before' => $before]);
	}
}
