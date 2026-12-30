<?php
/**
 * SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\LibreFinanceBrAccounting\Tests\Unit\Domain;

use DomainException;
use OCA\LibreFinanceBrAccounting\Domain\MeiRevenue;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MeiRevenueTest extends TestCase {
	/** @return array<string, array{int, string, bool, int, int}> year, opening, cargo, limit, months */
	public static function limits(): array {
		return [
			'2026, already open' => [2026, '2020-05-10', false, 8_100_000, 12],
			'2027' => [2027, '2026-12-31', false, 11_000_000, 12],
			'2028' => [2028, '2026-12-31', false, 14_000_000, 12],
			// The example of the Receita: opening in September counts four months, R$ 27.000,00.
			'opened in September 2026' => [2026, '2026-09-30', false, 2_700_000, 4],
			'opened in December 2027: a fraction is a whole month' => [2027, '2027-12-31', false, 916_667, 1],
			'opened in July 2027' => [2027, '2027-07-01', false, 5_500_002, 6],
			'opened in January 2027: never above the annual limit' => [2027, '2027-01-02', false, 11_000_000, 12],
			'cargo carrier' => [2027, '2020-01-01', true, 25_160_000, 12],
			'cargo carrier opened in November' => [2027, '2027-11-15', true, 4_193_334, 2],
		];
	}

	#[DataProvider('limits')]
	public function testLimit(int $year, string $openedOn, bool $cargo, int $limit, int $months): void {
		$result = MeiRevenue::limit($year, $openedOn, $cargo);
		self::assertSame([$limit, $months], [$result['limit'], $result['months']]);
		self::assertNotSame('', $result['source']);
		self::assertGreaterThanOrEqual($result['limit'], $result['annual']);
	}

	public function testLevelsChangeAtTheExactCent(): void {
		$limit = 11_000_000;
		foreach ([0 => 'ok', 8_799_999 => 'ok', 8_800_000 => 'near', 11_000_000 => 'near', 11_000_001 => 'exceeded',
			13_200_000 => 'exceeded', 13_200_001 => 'exceeded_over_20'] as $total => $level) {
			self::assertSame($level, MeiRevenue::level($total, $limit), (string)$total);
		}
	}

	/** @return array<string, array{string, string}> period, error */
	public static function badPeriods(): array {
		return [
			'not a month' => ['2026-13', 'invalid_month'],
			'trailing line break' => ["2026-10\n", 'invalid_month'],
			'before the opening' => ['2026-08', 'mei_before_opening'],
			'after the supported years' => ['2101-01', 'mei_year_unsupported'],
		];
	}

	#[DataProvider('badPeriods')]
	public function testRefusedPeriods(string $period, string $error): void {
		$this->expectException(DomainException::class);
		$this->expectExceptionMessage($error);
		MeiRevenue::requirePeriod($period, '2026-09-15');
	}

	public function testPeriodOfTheOpeningMonthAccepted(): void {
		MeiRevenue::requirePeriod('2026-09', '2026-09-15');
		$this->expectExceptionMessage('mei_year_unsupported');
		MeiRevenue::limit(2025, '2020-01-01', false);
	}
}
