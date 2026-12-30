<?php
/**
 * SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\LibreFinanceBrAccounting\Tests\Unit\Domain;

use DomainException;
use OCA\LibreFinanceBrAccounting\Domain\BusinessDays;
use OCA\LibreFinanceBrAccounting\Domain\ObligationCalendar;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ObligationCalendarTest extends TestCase {
	public function testNationalHolidaysOf2026(): void {
		foreach (['2026-01-01', '2026-02-16', '2026-02-17', '2026-04-03', '2026-04-21', '2026-06-04', '2026-11-20',
			'2026-12-25'] as $day) {
			self::assertTrue(BusinessDays::isHoliday(BusinessDays::date($day)), $day);
		}
		foreach (['2026-02-18', '2026-04-05', '2026-06-05', '2026-12-31'] as $day) {
			self::assertFalse(BusinessDays::isHoliday(BusinessDays::date($day)), $day);
		}
		self::assertFalse(BusinessDays::isHoliday(BusinessDays::date('2023-11-20')));
		self::assertSame('2026-01-15', BusinessDays::nth(2026, 1, 10)->format('Y-m-d'));
		self::assertSame('2026-05-29', BusinessDays::last(2026, 5)->format('Y-m-d'));
	}

	/** @return array<string, array{string, string, string, string}> obligation, period, due date, regime */
	public static function deadlines(): array {
		return [
			// Dates published in the Receita Federal agenda or the specialized press for these periods.
			'EFD-Contribuições Nov/2025' => ['efd_contribuicoes', '2025-11', '2026-01-15', 'lucro_presumido'],
			'EFD-Contribuições Apr/2026 (Corpus Christi)' => ['efd_contribuicoes', '2026-04', '2026-06-15', 'lucro_real'],
			'EFD-Contribuições Sep/2026 (Finados)' => ['efd_contribuicoes', '2026-09', '2026-11-16', 'lucro_real'],
			'EFD-Reinf May/2026' => ['efd_reinf', '2026-05', '2026-06-15', 'simples_nacional'],
			'EFD-Reinf Oct/2026, 15 on a Sunday: next business day' => ['efd_reinf', '2026-10', '2026-11-16', 'lucro_real'],
			'DCTFWeb Nov/2026' => ['dctfweb', '2026-11', '2026-12-31', 'lucro_presumido'],
			'ECD 2025' => ['ecd', '2025', '2026-05-29', 'lucro_presumido'],
			'ECF 2025' => ['ecf', '2025', '2026-07-31', 'lucro_real'],
			'IRPJ/CSLL 3rd quarter 2026' => ['irpj_csll_presumido', '2026-T3', '2026-10-30', 'lucro_presumido'],
			'CBS estimate Jan/2027' => ['cbs_estimate', '2027-01', '2027-02-26', 'lucro_real'],
			'CBS balance Jan/2027' => ['cbs_balance_early', '2027-01', '2027-03-31', 'lucro_real'],
			'CBS balance Jun/2027, 15 on a Sunday: previous business day' => ['cbs_balance', '2027-06', '2027-08-13',
				'lucro_real'],
			'IBS balance Feb/2027 paid with April' => ['ibs_balance_q1', '2027-02', '2027-04-30', 'lucro_presumido'],
			'Cooperative regime option for 2027' => ['cooperative_regime_option', '2026', '2026-10-31', 'lucro_presumido'],
		];
	}

	#[DataProvider('deadlines')]
	public function testDeadline(string $id, string $period, string $due, string $regime): void {
		$month = substr($due, 0, 7);
		$found = array_values(array_filter(ObligationCalendar::between($regime, true, $month, $month),
			static fn (array $o): bool => $o['id'] === $id && $o['period'] === $period));
		self::assertCount(1, $found, $id . ' ' . $period);
		self::assertSame($due, $found[0]['dueDate']);
		self::assertNotSame('', $found[0]['source']);
	}

	public function testSimplesNacionalHasOnlyTheCommonObligations(): void {
		$ids = array_unique(array_column(ObligationCalendar::between('simples_nacional', false, '2026-01', '2027-12'), 'id'));
		sort($ids);
		self::assertSame(['dctfweb', 'efd_reinf'], $ids);
	}

	/** @return list<array{string, string, string}> id, period and due date */
	private static function mei(string $from, string $to, ?string $openedOn = null): array {
		return array_map(static fn (array $o): array => [$o['id'], $o['period'], $o['dueDate']],
			ObligationCalendar::between('mei', false, $from, $to, null, $openedOn));
	}

	public function testMeiHasOnlyItsOwnObligations(): void {
		$ids = array_unique(array_column(ObligationCalendar::between('mei', false, '2027-01', '2028-12'), 'id'));
		sort($ids);
		self::assertSame(['das_mei', 'dasn_simei'], $ids);
		foreach (['simples_nacional', 'lucro_presumido', 'lucro_real'] as $regime) {
			self::assertNotContains('das_mei', array_column(ObligationCalendar::between($regime, true, '2027-01', '2027-12'), 'id'));
		}
	}

	public function testMeiDeadlines(): void {
		// 20 February 2027 is a Saturday: the next business day. The declaration never moves: 31 May 2026 is a Sunday.
		self::assertSame([['das_mei', '2027-01', '2027-02-22']], self::mei('2027-02', '2027-02'));
		self::assertSame([['das_mei', '2026-04', '2026-05-20'], ['dasn_simei', '2025', '2026-05-31']],
			self::mei('2026-05', '2026-05'));
	}

	public function testMeiObligationsStartWithTheOpening(): void {
		self::assertSame([['das_mei', '2026-11', '2026-12-21']], self::mei('2026-11', '2026-12', '2026-11-30'));
		self::assertNotContains('dasn_simei', array_column(self::mei('2026-05', '2026-05', '2026-01-10'), 0));
		self::assertContains('dasn_simei', array_column(self::mei('2027-05', '2027-05', '2026-12-31'), 0));
	}

	public function testCooperativeOptionOnlyForCooperatives(): void {
		$ids = static fn (bool $cooperative): array => array_column(
			ObligationCalendar::between('lucro_real', $cooperative, '2026-10', '2026-10'), 'id');
		self::assertContains('cooperative_regime_option', $ids(true));
		self::assertNotContains('cooperative_regime_option', $ids(false));
	}

	public function testCbsAndIbsOnlyInTheTransitionalPeriods(): void {
		$ids = array_column(ObligationCalendar::between('lucro_real', false, '2026-01', '2026-12'), 'id');
		self::assertSame([], array_values(array_filter($ids, static fn (string $id): bool => str_contains($id, 'bs_'))));
		$balances = array_filter(ObligationCalendar::between('lucro_real', false, '2027-12', '2027-12'),
			static fn (array $o): bool => $o['id'] === 'cbs_balance');
		self::assertSame(['2027-10'], array_column(array_values($balances), 'period'));
	}

	public function testCollectionStartLeavesOutEarlierCbsAndIbsDeadlines(): void {
		$items = ObligationCalendar::between('lucro_real', false, '2027-02', '2027-06', '2027-03');
		$reform = array_filter($items, static fn (array $o): bool => preg_match('/^(cbs|ibs)_/', $o['id']) === 1);
		self::assertNotEmpty($reform);
		self::assertSame([], array_values(array_filter($reform, static fn (array $o): bool => $o['period'] < '2027-03')));
		self::assertContains('dctfweb', array_column($items, 'id'));
		$legal = ObligationCalendar::between('lucro_real', false, '2027-02', '2027-02');
		self::assertContains('cbs_estimate', array_column($legal, 'id'));
	}

	public function testOrderedByDueDate(): void {
		$dates = array_column(ObligationCalendar::between('lucro_presumido', true, '2027-01', '2027-12'), 'dueDate');
		$sorted = $dates;
		sort($sorted);
		self::assertSame($sorted, $dates);
		self::assertNotEmpty($dates);
	}

	/** @return array<string, array{string, string, string}> */
	public static function invalidRanges(): array {
		return [
			'bad month' => ['2026-13', '2026-12', 'invalid_month'],
			'bad format' => ['2026-1', '2026-12', 'invalid_month'],
			'reversed' => ['2026-12', '2026-01', 'invalid_range'],
			'too long' => ['2026-01', '2028-01', 'range_too_long'],
		];
	}

	#[DataProvider('invalidRanges')]
	public function testInvalidRanges(string $from, string $to, string $error): void {
		$this->expectExceptionObject(new DomainException($error));
		ObligationCalendar::between('lucro_real', false, $from, $to);
	}
}
