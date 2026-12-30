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
use OCA\LibreFinanceBrAccounting\Domain\ObligationCalendar;
use OCA\LibreFinanceBrAccounting\ResponseDefinitions;

/**
 * Obligations calendar of a company from its stored fiscal profile.
 *
 * @psalm-import-type LibreFinanceBrAccountingObligationCalendar from ResponseDefinitions
 */
final class ObligationService {
	public function __construct(
		private FinanceApi $finance,
		private ProfileService $profiles,
		private CollectionStart $start,
	) {
	}

	/**
	 * @return LibreFinanceBrAccountingObligationCalendar
	 * @throws DomainException profile_not_found, invalid_month, invalid_range, range_too_long
	 */
	public function calendar(int $spaceId, int $companyId, string $from, string $to): array {
		$this->finance->requireModule($spaceId, Application::APP_ID);
		$profile = $this->profiles->row($spaceId, $companyId);
		if ($profile === null) {
			throw new DomainException('profile_not_found');
		}
		return [
			'companyId' => $companyId,
			'from' => $from,
			'to' => $to,
			'obligations' => ObligationCalendar::between((string)$profile['tax_regime'],
				(bool)(int)$profile['cooperative'], $from, $to, $this->start->period(),
				$profile['mei_opened_on'] === null ? null : (string)$profile['mei_opened_on']),
		];
	}
}
