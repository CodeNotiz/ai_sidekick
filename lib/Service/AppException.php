<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\MammouthAssistant\Service;

/**
 * Erwarteter Fehler mit einer Meldung, die der Nutzer lesen darf.
 * Landet bewusst nicht im Nextcloud-Protokoll.
 */
class AppException extends \Exception {
	public function __construct(string $message, int $status = 400) {
		parent::__construct($message, $status);
	}
}
