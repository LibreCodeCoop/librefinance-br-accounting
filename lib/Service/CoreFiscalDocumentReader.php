<?php
/**
 * SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\LibreFinanceBrAccounting\Service;

use DomainException;
use OCA\LibreFinance\PublicAPI\FinanceApi;
use OCA\LibreFinanceBrAccounting\AppInfo\Application;

/** Reads the documents through FinanceApi::fiscalDocuments, page by page. */
final class CoreFiscalDocumentReader implements FiscalDocumentReader {
	/** A month of a busy company stays far below this; past it the read fails closed. */
	private const MAX_PAGES = 50;

	public function __construct(
		private FinanceApi $finance,
	) {
	}

	public function documents(int $spaceId, string $sourceId, string $from, string $to): array {
		if (!method_exists($this->finance, 'fiscalDocuments')) {
			throw new DomainException('core_upgrade_required');
		}
		$documents = [];
		$after = '';
		for ($page = 0; $page < self::MAX_PAGES; $page++) {
			$result = $this->finance->fiscalDocuments($spaceId, Application::APP_ID, $sourceId, $from, $to, $after);
			array_push($documents, ...$result['documents']);
			if ($result['nextAfterKey'] === null) {
				return $documents;
			}
			$after = $result['nextAfterKey'];
		}
		throw new DomainException('too_many_documents');
	}
}
