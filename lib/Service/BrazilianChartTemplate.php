<?php
/**
 * SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\LibreFinanceBrAccounting\Service;

use OCA\LibreFinance\PublicAPI\AccountTemplateInterface;
use OCA\LibreFinanceBrAccounting\AppInfo\Application;
use OCA\LibreFinanceBrAccounting\Domain\BrazilianChart;

/**
 * The Brazilian starting chart as a core chart of accounts template (preview,
 * explicit confirmation, existing accounts never changed).
 */
final class BrazilianChartTemplate implements AccountTemplateInterface {
	public function id(): string {
		return BrazilianChart::ID;
	}

	public function appId(): string {
		return Application::APP_ID;
	}

	public function label(): string {
		return 'Plano de contas brasileiro (reforma tributária, cooperativas)';
	}

	public function version(): int {
		return BrazilianChart::VERSION;
	}

	public function accounts(): array {
		return BrazilianChart::accounts();
	}

	public function mappingsValidFrom(): string {
		return '2026-01-01';
	}
}
