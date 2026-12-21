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
 * DARF requests of the company's own CBS (PCONT): one row per request, with
 * its ticket and status, and the DARF once generated (Pix code, bar code,
 * PDF link, deadline and amounts in BIGINT cents).
 */
final class Version000600Date20261221220000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		if (!$schema->hasTable('lfba_darfs')) {
			$t = $schema->createTable('lfba_darfs');
			$t->addColumn('id', 'bigint', ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$t->addColumn('space_id', 'bigint', ['notnull' => true, 'unsigned' => true]);
			$t->addColumn('company_id', 'bigint', ['notnull' => true, 'unsigned' => true]);
			$t->addColumn('environment', 'string', ['notnull' => true, 'length' => 16]);
			$t->addColumn('period', 'string', ['notnull' => true, 'length' => 7]);
			$t->addColumn('partial_amount', 'bigint', ['notnull' => false]);
			$t->addColumn('ticket', 'string', ['notnull' => false, 'length' => 64]);
			$t->addColumn('status', 'string', ['notnull' => true, 'length' => 16]);
			$t->addColumn('error_code', 'string', ['notnull' => false, 'length' => 64]);
			$t->addColumn('result_code', 'string', ['notnull' => false, 'length' => 64]);
			$t->addColumn('message', 'string', ['notnull' => false, 'length' => 500]);
			$t->addColumn('pix_code', 'string', ['notnull' => false, 'length' => 512]);
			$t->addColumn('barcode', 'string', ['notnull' => false, 'length' => 48]);
			$t->addColumn('pdf_url', 'text', ['notnull' => false]);
			$t->addColumn('due_date', 'string', ['notnull' => false, 'length' => 10]);
			$t->addColumn('principal', 'bigint', ['notnull' => false]);
			$t->addColumn('fine', 'bigint', ['notnull' => false]);
			$t->addColumn('interest', 'bigint', ['notnull' => false]);
			$t->addColumn('total', 'bigint', ['notnull' => false]);
			$t->addColumn('requested_by', 'string', ['notnull' => true, 'length' => 64]);
			$t->addColumn('requested_at', 'bigint', ['notnull' => true]);
			$t->addColumn('checked_at', 'bigint', ['notnull' => false]);
			$t->addColumn('completed_at', 'bigint', ['notnull' => false]);
			$t->setPrimaryKey(['id']);
			$t->addIndex(['space_id', 'company_id', 'environment', 'period'], 'lfba_darf_period');
			$t->addIndex(['status'], 'lfba_darf_status');
		}
		return $schema;
	}
}
