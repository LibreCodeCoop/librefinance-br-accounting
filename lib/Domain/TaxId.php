<?php
/**
 * SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\LibreFinanceBrAccounting\Domain;

/**
 * Brazilian tax ids: CPF (11 digits) and CNPJ (14 characters, numeric or the
 * alphanumeric form introduced in July 2026: 12 characters [0-9A-Z] and two
 * numeric check digits, each character weighted by its ASCII code minus 48).
 */
final class TaxId {
	/** Upper case without punctuation; null when it is neither a valid CPF nor a valid CNPJ. */
	public static function normalize(string $value): ?string {
		$value = strtoupper((string)preg_replace('/[\s.\/-]/', '', $value));
		return self::isCpf($value) || self::isCnpj($value) ? $value : null;
	}

	public static function isCpf(string $value): bool {
		if (preg_match('/^[0-9]{11}$/D', $value) !== 1 || preg_match('/^(\d)\1{10}$/D', $value) === 1) {
			return false;
		}
		for ($length = 9; $length < 11; $length++) {
			$sum = 0;
			for ($i = 0; $i < $length; $i++) {
				$sum += (int)$value[$i] * ($length + 1 - $i);
			}
			$digit = ($sum * 10) % 11 % 10;
			if ($digit !== (int)$value[$length]) {
				return false;
			}
		}
		return true;
	}

	public static function isCnpj(string $value): bool {
		if (preg_match('/^[0-9A-Z]{12}[0-9]{2}$/D', $value) !== 1 || preg_match('/^(\d)\1{13}$/D', $value) === 1) {
			return false;
		}
		foreach ([12, 13] as $length) {
			$sum = 0;
			$weight = $length - 7;
			for ($i = 0; $i < $length; $i++) {
				$sum += (ord($value[$i]) - 48) * $weight;
				$weight = $weight === 2 ? 9 : $weight - 1;
			}
			$rest = $sum % 11;
			if (($rest < 2 ? 0 : 11 - $rest) !== (int)$value[$length]) {
				return false;
			}
		}
		return true;
	}
}
