<?php
/**
 * SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\LibreFinanceBrAccounting\Domain;

use DomainException;

/**
 * Gross revenue limit of a microempreendedor individual (MEI) and where the
 * revenue of a year stands against it. Pure, amounts in BRL cents.
 *
 * The limits are the table below, each with its norm, read on 29/12/2026. In
 * the opening year the limit is the monthly value times the months from the
 * opening to December, a fraction counting as a month (LC 123/2006, art. 18-A,
 * § 2º). The cargo carrier (transportador autônomo de cargas) has its own
 * limit (art. 18-F), which LC 238/2026 did not change.
 */
final class MeiRevenue {
	/** First year with a limit in the table: earlier years are not followed here. */
	public const FIRST_YEAR = 2026;
	public const LAST_YEAR = 2100;
	/** Warning threshold of this app (not a legal one): 80% of the limit. */
	public const NEAR_PERCENT = 80;

	/** @var array<int, array{int, int, string}> first year => annual limit, monthly limit, source */
	private const GENERAL = [
		2026 => [8_100_000, 675_000, 'LC 123/2006, art. 18-A, §§ 1º e 2º (redação anterior à LC 238/2026)'],
		2027 => [11_000_000, 916_667, 'LC 238/2026, art. 2º; Resolução CGSN 140/2018, art. 100 (redação da Resolução CGSN 198/2026)'],
		2028 => [14_000_000, 1_166_667, 'LC 123/2006, art. 18-A, §§ 1º e 2º (redação da LC 238/2026, com a condição orçamentária do art. 3º)'],
	];
	private const CARGO = [25_160_000, 2_096_667, 'LC 123/2006, art. 18-F (LC 188/2021)'];

	/**
	 * @param string $openedOn opening date (Y-m-d)
	 * @return array{annual: int, limit: int, months: int, source: string}
	 * @throws DomainException mei_year_unsupported, mei_before_opening
	 */
	public static function limit(int $year, string $openedOn, bool $cargo): array {
		if ($year < self::FIRST_YEAR || $year > self::LAST_YEAR) {
			throw new DomainException('mei_year_unsupported');
		}
		$openedYear = (int)substr($openedOn, 0, 4);
		if ($year < $openedYear) {
			throw new DomainException('mei_before_opening');
		}
		$row = self::GENERAL[2026];
		foreach (self::GENERAL as $from => $values) {
			if ($year >= $from) {
				$row = $values;
			}
		}
		[$annual, $monthly, $source] = $cargo ? self::CARGO : $row;
		$months = $year === $openedYear ? 13 - (int)substr($openedOn, 5, 2) : 12;
		return [
			'annual' => $annual,
			// Twelve monthly values add up to a few cents over the annual limit: never above it.
			'limit' => $months === 12 ? $annual : min($annual, $monthly * $months),
			'months' => $months,
			'source' => $source,
		];
	}

	/**
	 * ok, near (from 80% of the limit), exceeded (over it, by at most 20%) or
	 * exceeded_over_20: the law gives the last two different effects.
	 *
	 * @return 'ok'|'near'|'exceeded'|'exceeded_over_20'
	 */
	public static function level(int $total, int $limit): string {
		return match (true) {
			$total * 5 > $limit * 6 => 'exceeded_over_20',
			$total > $limit => 'exceeded',
			$total * 100 >= $limit * self::NEAR_PERCENT => 'near',
			default => 'ok',
		};
	}

	/**
	 * Refuses a month before the opening or outside the supported years.
	 *
	 * @throws DomainException invalid_month, mei_before_opening, mei_year_unsupported
	 */
	public static function requirePeriod(string $period, string $openedOn): void {
		if (preg_match('/^[0-9]{4}-(0[1-9]|1[0-2])$/D', $period) !== 1) {
			throw new DomainException('invalid_month');
		}
		if ($period < substr($openedOn, 0, 7)) {
			throw new DomainException('mei_before_opening');
		}
		self::limit((int)substr($period, 0, 4), $openedOn, false);
	}
}
