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

class Version11903Date20261211090000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		if ($schema->hasTable('deck_label_scopes')) {
			return null;
		}

		$table = $schema->createTable('deck_label_scopes');
		$table->addColumn('label_id', 'integer', ['notnull' => true]);
		$table->addColumn('stack_id', 'integer', ['notnull' => true]);
		$table->addColumn('title', 'string', ['notnull' => true, 'length' => 100]);
		$table->setPrimaryKey(['label_id']);
		$table->addUniqueIndex(['stack_id', 'title'], 'deck_label_stack_title');

		return $schema;
	}
}
