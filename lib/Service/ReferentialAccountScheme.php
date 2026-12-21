<?php
/**
 * SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\LibreFinanceBrAccounting\Service;

use OCA\LibreFinance\PublicAPI\AccountSchemeInterface;
use OCA\LibreFinanceBrAccounting\AppInfo\Application;
use OCA\LibreFinanceBrAccounting\Domain\ReferentialCode;

/** The Receita Federal referential chart of accounts as a core account mapping scheme. */
final class ReferentialAccountScheme implements AccountSchemeInterface {
	public const ID = 'br.rfb.referencial';

	public function id(): string {
		return self::ID;
	}

	public function appId(): string {
		return Application::APP_ID;
	}

	public function label(): string {
		return 'Plano de contas referencial (Receita Federal)';
	}

	public function isValidCode(string $code): bool {
		return ReferentialCode::isValid($code);
	}

	public function describeCode(string $code): ?string {
		return null;
	}
}
