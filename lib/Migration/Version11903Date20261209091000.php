<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Deck\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

class Version11903Date20261209091000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if (!$schema->hasTable('deck_personal_labels')) {
			$table = $schema->createTable('deck_personal_labels');
			$table->addColumn('id', 'integer', ['notnull' => true, 'autoincrement' => true]);
			$table->addColumn('owner', 'string', ['notnull' => true, 'length' => 64]);
			$table->addColumn('title', 'string', ['notnull' => true, 'length' => 100]);
			$table->addColumn('color', 'string', ['notnull' => true, 'length' => 6]);
			$table->setPrimaryKey(['id']);
			$table->addUniqueIndex(['owner', 'title'], 'deck_personal_owner_title');
		}

		$table = $schema->getTable('deck_labels');
		if (!$table->hasColumn('personal_label_id')) {
			$table->addColumn('personal_label_id', 'integer', ['notnull' => false, 'default' => null]);
		}
		if (!$table->hasIndex('deck_label_personal_board')) {
			$table->addUniqueIndex(['personal_label_id', 'board_id'], 'deck_label_personal_board');
		}

		return $schema;
	}
}
