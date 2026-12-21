<?php
/**
 * SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\LibreFinanceBrAccounting\Service;

/** Issued fiscal documents of a workspace, as the core's fiscal document sources give them. */
interface FiscalDocumentReader {
	/** Source of the national NFS-e (the NFS-e app). */
	public const NFSE_SOURCE = 'nfse.national';

	/**
	 * Every document of the source with competence in [from, to], in key order.
	 *
	 * @return list<array<string, mixed>> FiscalDocument::toArray() rows
	 * @throws \DomainException fiscal_source_not_found, fiscal_source_unavailable, core_upgrade_required, ...
	 */
	public function documents(int $spaceId, string $sourceId, string $from, string $to): array;
}
