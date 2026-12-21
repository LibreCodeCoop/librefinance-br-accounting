<?php
/**
 * SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\LibreFinanceBrAccounting\Service;

use OCA\LibreFinanceBrAccounting\AppInfo\Application;
use OCA\LibreFinanceBrAccounting\Domain\Cbs\CbsMonthlyPosting;
use OCP\IAppConfig;

/**
 * First month (YYYY-MM) in which CBS and IBS are collected: earlier periods
 * are informational, so nothing of them is posted, paid by DARF or shown as a
 * CBS/IBS deadline. The date has moved by court decision before, so it is an
 * app setting (`occ config:app:set librefinance_br_accounting collection_start
 * --value=YYYY-MM`) and not code; an empty or invalid value means the default.
 */
final class CollectionStart {
	public const KEY = 'collection_start';

	public function __construct(
		private IAppConfig $config,
	) {
	}

	public function period(): string {
		return CbsMonthlyPosting::start($this->config->getValueString(Application::APP_ID, self::KEY, ''));
	}
}
