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
 * Requests to the CBS assisted assessment API (one row per request, with
 * its ticket and status) and the items of their result files, one row per
 * debit, credit or payment line, replaced by key as the incremental files
 * arrive. Amounts are BIGINT cents, timestamps BIGINT Unix seconds, periods
 * "YYYY-MM".
 */
final class Version000300Date20261221150000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if (!$schema->hasTable('lfba_cbs_requests')) {
			$t = $schema->createTable('lfba_cbs_requests');
			$t->addColumn('id', 'bigint', ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$t->addColumn('space_id', 'bigint', ['notnull' => true, 'unsigned' => true]);
			$t->addColumn('company_id', 'bigint', ['notnull' => true, 'unsigned' => true]);
			$t->addColumn('environment', 'string', ['notnull' => true, 'length' => 16]);
			$t->addColumn('kind', 'string', ['notnull' => true, 'length' => 16]);
			$t->addColumn('ticket', 'string', ['notnull' => false, 'length' => 64]);
			$t->addColumn('status', 'string', ['notnull' => true, 'length' => 16]);
			$t->addColumn('error_code', 'string', ['notnull' => false, 'length' => 64]);
			$t->addColumn('items', 'integer', ['notnull' => false]);
			$t->addColumn('requested_by', 'string', ['notnull' => true, 'length' => 64]);
			$t->addColumn('requested_at', 'bigint', ['notnull' => true]);
			$t->addColumn('checked_at', 'bigint', ['notnull' => false]);
			$t->addColumn('completed_at', 'bigint', ['notnull' => false]);
			$t->setPrimaryKey(['id']);
			$t->addIndex(['space_id', 'company_id', 'environment', 'kind', 'requested_at'], 'lfba_cbsr_company');
			$t->addIndex(['status'], 'lfba_cbsr_status');
		}

		if (!$schema->hasTable('lfba_cbs_items')) {
			$t = $schema->createTable('lfba_cbs_items');
			$t->addColumn('id', 'bigint', ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$t->addColumn('space_id', 'bigint', ['notnull' => true, 'unsigned' => true]);
			$t->addColumn('company_id', 'bigint', ['notnull' => true, 'unsigned' => true]);
			$t->addColumn('environment', 'string', ['notnull' => true, 'length' => 16]);
			$t->addColumn('kind', 'string', ['notnull' => true, 'length' => 16]);
			$t->addColumn('item_key', 'string', ['notnull' => true, 'length' => 64]);
			$t->addColumn('period', 'string', ['notnull' => true, 'length' => 7]);
			$t->addColumn('amount', 'bigint', ['notnull' => true]);
			$t->addColumn('balance', 'bigint', ['notnull' => true]);
			$t->addColumn('origin', 'integer', ['notnull' => false]);
			$t->addColumn('document', 'integer', ['notnull' => false]);
			$t->addColumn('document_key', 'string', ['notnull' => false, 'length' => 100]);
			$t->addColumn('item_date', 'string', ['notnull' => false, 'length' => 32]);
			$t->addColumn('data', 'text', ['notnull' => true]);
			$t->addColumn('request_id', 'bigint', ['notnull' => true, 'unsigned' => true]);
			$t->addColumn('updated_at', 'bigint', ['notnull' => true]);
			$t->setPrimaryKey(['id']);
			$t->addUniqueIndex(['space_id', 'company_id', 'environment', 'kind', 'item_key'], 'lfba_cbsi_key');
			$t->addIndex(['space_id', 'company_id', 'environment', 'period'], 'lfba_cbsi_period');
		}

		return $schema;
	}
}
