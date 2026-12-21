<?php
/**
 * SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\LibreFinanceBrAccounting\Domain;

/**
 * Format of a code of the Receita Federal referential chart of accounts
 * (plano de contas referencial, ECD/ECF): a group digit followed by up to
 * six dotted levels of two digits, such as 1.01.01.01.01. Membership in the
 * published tables is checked by the chart slice; this is the format only.
 */
final class ReferentialCode {
	public static function isValid(string $code): bool {
		return preg_match('/^[1-9](\.[0-9]{2}){0,6}$/D', $code) === 1;
	}
}
