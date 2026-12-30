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
 * MEI: the opening date and the cargo carrier flag of the fiscal profile, and
 * the gross revenue recorded per month, products and services apart (BIGINT
 * cents).
 */
final class Version000700Date20261230100000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		$profiles = $schema->getTable('lfba_profiles');
		if (!$profiles->hasColumn('mei_opened_on')) {
			$profiles->addColumn('mei_opened_on', 'string', ['notnull' => false, 'length' => 10]);
			$profiles->addColumn('mei_cargo', 'smallint', ['notnull' => true, 'default' => 0]);
		}
		if (!$schema->hasTable('lfba_mei_revenue')) {
			$t = $schema->createTable('lfba_mei_revenue');
			$t->addColumn('id', 'bigint', ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$t->addColumn('space_id', 'bigint', ['notnull' => true, 'unsigned' => true]);
			$t->addColumn('company_id', 'bigint', ['notnull' => true, 'unsigned' => true]);
			$t->addColumn('period', 'string', ['notnull' => true, 'length' => 7]);
			$t->addColumn('products', 'bigint', ['notnull' => true]);
			$t->addColumn('services', 'bigint', ['notnull' => true]);
			$t->addColumn('updated_by', 'string', ['notnull' => true, 'length' => 64]);
			$t->addColumn('updated_at', 'bigint', ['notnull' => true]);
			$t->setPrimaryKey(['id']);
			$t->addUniqueIndex(['space_id', 'company_id', 'period'], 'lfba_mei_period');
		}
		return $schema;
	}
}
