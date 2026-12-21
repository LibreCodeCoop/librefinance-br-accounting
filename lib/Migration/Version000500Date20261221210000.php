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
 * Postings of single fiscal documents (the CBS and IBS of each issued
 * NFS-e): the document's key in its source, null for monthly postings.
 */
final class Version000500Date20261221210000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		$t = $schema->getTable('lfba_postings');
		if (!$t->hasColumn('document_key')) {
			$t->addColumn('document_key', 'string', ['notnull' => false, 'length' => 128]);
			$t->addIndex(['space_id', 'company_id', 'kind', 'document_key'], 'lfba_post_doc');
		}
		return $schema;
	}
}
