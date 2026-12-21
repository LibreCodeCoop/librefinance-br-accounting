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
 * Ledger accounts a company's postings use, one per role (CBS payable,
 * appropriated credit, ...), and the postings made in the core ledger, one
 * row per idempotency key: a changed file voids the old key and posts a new
 * one. Timestamps BIGINT Unix seconds, amounts BIGINT cents, periods "YYYY-MM".
 */
final class Version000400Date20261221190000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if (!$schema->hasTable('lfba_posting_accounts')) {
			$t = $schema->createTable('lfba_posting_accounts');
			$t->addColumn('id', 'bigint', ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$t->addColumn('space_id', 'bigint', ['notnull' => true, 'unsigned' => true]);
			$t->addColumn('company_id', 'bigint', ['notnull' => true, 'unsigned' => true]);
			$t->addColumn('role', 'string', ['notnull' => true, 'length' => 40]);
			$t->addColumn('account_id', 'bigint', ['notnull' => true, 'unsigned' => true]);
			$t->addColumn('updated_by', 'string', ['notnull' => true, 'length' => 64]);
			$t->addColumn('updated_at', 'bigint', ['notnull' => true]);
			$t->setPrimaryKey(['id']);
			$t->addUniqueIndex(['space_id', 'company_id', 'role'], 'lfba_pacc_role');
		}

		if (!$schema->hasTable('lfba_postings')) {
			$t = $schema->createTable('lfba_postings');
			$t->addColumn('id', 'bigint', ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$t->addColumn('space_id', 'bigint', ['notnull' => true, 'unsigned' => true]);
			$t->addColumn('company_id', 'bigint', ['notnull' => true, 'unsigned' => true]);
			$t->addColumn('kind', 'string', ['notnull' => true, 'length' => 16]);
			$t->addColumn('period', 'string', ['notnull' => true, 'length' => 7]);
			$t->addColumn('idem_key', 'string', ['notnull' => true, 'length' => 64]);
			$t->addColumn('payload_hash', 'string', ['notnull' => true, 'length' => 64]);
			$t->addColumn('amount', 'bigint', ['notnull' => true]);
			$t->addColumn('journals', 'integer', ['notnull' => true]);
			$t->addColumn('status', 'string', ['notnull' => true, 'length' => 16]);
			$t->addColumn('posted_by', 'string', ['notnull' => true, 'length' => 64]);
			$t->addColumn('posted_at', 'bigint', ['notnull' => true]);
			$t->addColumn('voided_at', 'bigint', ['notnull' => false]);
			$t->setPrimaryKey(['id']);
			$t->addUniqueIndex(['space_id', 'company_id', 'idem_key'], 'lfba_post_key');
			$t->addIndex(['space_id', 'company_id', 'kind', 'period'], 'lfba_post_period');
		}

		return $schema;
	}
}
