<?php
/**
 * SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\LibreFinanceBrAccounting\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Associates of a cooperative company (tax id, admission and withdrawal
 * dates) and the append-only log of their changes. Dates are Y-m-d strings,
 * timestamps BIGINT Unix seconds.
 */
final class Version000200Date20261221120000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if (!$schema->hasTable('lfba_associates')) {
			$t = $schema->createTable('lfba_associates');
			$t->addColumn('id', 'bigint', ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$t->addColumn('space_id', 'bigint', ['notnull' => true, 'unsigned' => true]);
			$t->addColumn('company_id', 'bigint', ['notnull' => true, 'unsigned' => true]);
			$t->addColumn('tax_id', 'string', ['notnull' => true, 'length' => 14]);
			$t->addColumn('name', 'string', ['notnull' => true, 'length' => 190]);
			$t->addColumn('admitted_on', 'string', ['notnull' => false, 'length' => 10]);
			$t->addColumn('left_on', 'string', ['notnull' => false, 'length' => 10]);
			$t->addColumn('updated_by', 'string', ['notnull' => true, 'length' => 64]);
			$t->addColumn('updated_at', 'bigint', ['notnull' => true]);
			$t->setPrimaryKey(['id']);
			$t->addUniqueIndex(['space_id', 'company_id', 'tax_id'], 'lfba_assoc_tax');
		}

		if (!$schema->hasTable('lfba_associate_log')) {
			$t = $schema->createTable('lfba_associate_log');
			$t->addColumn('id', 'bigint', ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$t->addColumn('space_id', 'bigint', ['notnull' => true, 'unsigned' => true]);
			$t->addColumn('company_id', 'bigint', ['notnull' => true, 'unsigned' => true]);
			$t->addColumn('associate_id', 'bigint', ['notnull' => true, 'unsigned' => true]);
			$t->addColumn('action', 'string', ['notnull' => true, 'length' => 16]);
			$t->addColumn('before_state', 'text', ['notnull' => false]);
			$t->addColumn('after_state', 'text', ['notnull' => false]);
			$t->addColumn('actor', 'string', ['notnull' => true, 'length' => 64]);
			$t->addColumn('created_at', 'bigint', ['notnull' => true]);
			$t->setPrimaryKey(['id']);
			$t->addIndex(['space_id', 'company_id', 'id'], 'lfba_alog_company');
		}

		return $schema;
	}
}
