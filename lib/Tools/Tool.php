<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\AiSidekick\Tools;

/** Ein Werkzeug, wie es dem Modell beschrieben wird. */
class Tool {
	/**
	 * @param string $name eindeutig über alle Quellen, höchstens 64 Zeichen aus a-z, 0-9 und _
	 * @param array $schema JSON-Schema der Angaben
	 * @param bool $readOnly false, wenn der Aufruf etwas ändert. Dann muss die Quelle eine ActionSource sein
	 */
	public function __construct(
		public readonly string $name,
		public readonly string $description,
		public readonly array $schema,
		public readonly bool $readOnly = true,
	) {
	}
}
