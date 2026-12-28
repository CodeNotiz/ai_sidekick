<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\MammouthAssistant\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/** Welche Werkzeuge eine Antwort benutzt hat (JSON), ohne deren Ergebnisse. */
class Version1006Date20261228000000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		$table = $schema->getTable('mammouth_messages');
		if ($table->hasColumn('steps')) {
			return null;
		}
		$table->addColumn('steps', Types::TEXT, ['notnull' => false]);
		return $schema;
	}
}
