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
 * Fiscal profile of each company of a workspace and the government API
 * credentials of each company (the client secret is not stored here: it lives
 * encrypted in the Nextcloud credentials manager). Timestamps are BIGINT Unix
 * seconds.
 */
final class Version000100Date20261221000000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if (!$schema->hasTable('lfba_profiles')) {
			$t = $schema->createTable('lfba_profiles');
			$t->addColumn('space_id', 'bigint', ['notnull' => true, 'unsigned' => true]);
			$t->addColumn('company_id', 'bigint', ['notnull' => true, 'unsigned' => true]);
			$t->addColumn('cnpj', 'string', ['notnull' => true, 'length' => 14]);
			$t->addColumn('tax_regime', 'string', ['notnull' => true, 'length' => 32]);
			$t->addColumn('cooperative', 'smallint', ['notnull' => true, 'default' => 0]);
			$t->addColumn('cooperative_regime_year', 'integer', ['notnull' => false]);
			$t->addColumn('environment', 'string', ['notnull' => true, 'length' => 16]);
			$t->addColumn('updated_by', 'string', ['notnull' => true, 'length' => 64]);
			$t->addColumn('updated_at', 'bigint', ['notnull' => true]);
			$t->setPrimaryKey(['space_id', 'company_id']);
		}

		if (!$schema->hasTable('lfba_credentials')) {
			$t = $schema->createTable('lfba_credentials');
			$t->addColumn('space_id', 'bigint', ['notnull' => true, 'unsigned' => true]);
			$t->addColumn('company_id', 'bigint', ['notnull' => true, 'unsigned' => true]);
			$t->addColumn('kind', 'string', ['notnull' => true, 'length' => 16]);
			$t->addColumn('environment', 'string', ['notnull' => true, 'length' => 16]);
			$t->addColumn('client_id', 'string', ['notnull' => true, 'length' => 128]);
			$t->addColumn('updated_by', 'string', ['notnull' => true, 'length' => 64]);
			$t->addColumn('updated_at', 'bigint', ['notnull' => true]);
			$t->setPrimaryKey(['space_id', 'company_id', 'kind', 'environment']);
		}

		return $schema;
	}
}
