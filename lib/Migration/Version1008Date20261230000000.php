<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\AiSidekick\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/** Änderungen, die das Modell vorschlägt und der Nutzer bestätigen muss */
class Version1008Date20261230000000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		if ($schema->hasTable('ai_sidekick_actions')) {
			return null;
		}
		$table = $schema->createTable('ai_sidekick_actions');
		$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
		$table->addColumn('chat_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
		$table->addColumn('message_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
		$table->addColumn('tool', Types::STRING, ['notnull' => true, 'length' => 64]);
		$table->addColumn('state', Types::STRING, ['notnull' => true, 'length' => 16]);
		// Was ausgeführt wird und was der Nutzer davon sieht (beides JSON)
		$table->addColumn('data', Types::TEXT, ['notnull' => false]);
		$table->addColumn('view', Types::TEXT, ['notnull' => false]);
		$table->setPrimaryKey(['id']);
		$table->addIndex(['chat_id'], 'ai_sidekick_act_chat');
		return $schema;
	}
}
