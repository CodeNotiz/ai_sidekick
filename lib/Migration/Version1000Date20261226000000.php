<?php

declare(strict_types=1);

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\MammouthAssistant\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

class Version1000Date20261226000000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if (!$schema->hasTable('mammouth_chats')) {
			$table = $schema->createTable('mammouth_chats');
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$table->addColumn('user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
			$table->addColumn('title', Types::STRING, ['notnull' => false, 'length' => 200]);
			$table->addColumn('model', Types::STRING, ['notnull' => false, 'length' => 128]);
			$table->addColumn('updated_at', Types::BIGINT, ['notnull' => true, 'unsigned' => true, 'default' => 0]);
			$table->setPrimaryKey(['id']);
			$table->addIndex(['user_id', 'updated_at'], 'mammouth_chat_user');
		}

		if (!$schema->hasTable('mammouth_messages')) {
			$table = $schema->createTable('mammouth_messages');
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$table->addColumn('chat_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
			$table->addColumn('role', Types::STRING, ['notnull' => true, 'length' => 16]);
			$table->addColumn('content', Types::TEXT, ['notnull' => false]);
			// Metadaten der Anhänge (JSON) und der daraus gelesene Text. Beides getrennt,
			// damit der Dateitext nicht bei jedem Öffnen zum Browser geschickt wird.
			$table->addColumn('attachments', Types::TEXT, ['notnull' => false]);
			$table->addColumn('file_text', Types::TEXT, ['notnull' => false]);
			$table->addColumn('model', Types::STRING, ['notnull' => false, 'length' => 128]);
			$table->addColumn('cost', Types::FLOAT, ['notnull' => false]);
			$table->addColumn('finish', Types::STRING, ['notnull' => false, 'length' => 32]);
			$table->addColumn('created_at', Types::BIGINT, ['notnull' => true, 'unsigned' => true, 'default' => 0]);
			$table->setPrimaryKey(['id']);
			$table->addIndex(['chat_id', 'id'], 'mammouth_msg_chat');
		}

		return $schema;
	}
}
