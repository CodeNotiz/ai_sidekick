<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\MammouthAssistant\Service;

/** Der Browser hat die Verbindung beendet, z. B. über den Stopp-Knopf. */
class ClientGoneException extends \RuntimeException {
}
