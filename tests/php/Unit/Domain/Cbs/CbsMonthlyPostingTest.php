<?php
/**
 * SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\LibreFinanceBrAccounting\Tests\Unit\Domain\Cbs;

use DomainException;
use OCA\LibreFinanceBrAccounting\Domain\BrazilianChart;
use OCA\LibreFinanceBrAccounting\Domain\Cbs\CbsMonthlyPosting;
use PHPUnit\Framework\TestCase;

final class CbsMonthlyPostingTest extends TestCase {
	private const ACCOUNTS = ['cbs_credit_appropriated' => 11, 'purchase_credit_recovery' => 12, 'cbs_payable' => 13];

	public function testTotalsSumAppropriatedAndUsedCredits(): void {
		$totals = CbsMonthlyPosting::totals([
			['cbs' => ['apurado' => 50, 'apropriacao' => ['apropriado' => 50, 'utilizacao' => ['utilizado' => 20.25]]]],
			['cbs' => ['apurado' => 7]],
			['cbs' => ['apurado' => 3, 'apropriacao' => ['apropriado' => '3.10']]],
		]);
		self::assertSame(['appropriated' => 5310, 'used' => 2025], $totals);
	}

	public function testJournalsMoveTheCreditsOnTheLastDayOfThePeriod(): void {
		$journals = CbsMonthlyPosting::journals('2027-02', ['appropriated' => 5310, 'used' => 2025], self::ACCOUNTS);
		self::assertSame([
			['date' => '2027-02-28', 'description' => 'CBS 02/2027: créditos apropriados', 'reference' => 'cbs-2027-02-apropriados',
				'lines' => [['accountId' => 11, 'debitMinor' => 5310], ['accountId' => 12, 'creditMinor' => 5310]]],
			['date' => '2027-02-28', 'description' => 'CBS 02/2027: créditos utilizados na compensação', 'reference' => 'cbs-2027-02-utilizados',
				'lines' => [['accountId' => 13, 'debitMinor' => 2025], ['accountId' => 11, 'creditMinor' => 2025]]],
		], $journals);
	}

	public function testZeroTotalsGiveNoJournal(): void {
		self::assertSame([], CbsMonthlyPosting::journals('2027-01', ['appropriated' => 0, 'used' => 0], self::ACCOUNTS));
		self::assertCount(1, CbsMonthlyPosting::journals('2027-01', ['appropriated' => 1, 'used' => 0], self::ACCOUNTS));
	}

	public function testEveryRoleNeedsAnAccount(): void {
		$this->expectExceptionObject(new DomainException('posting_accounts_missing'));
		CbsMonthlyPosting::journals('2027-01', ['appropriated' => 1, 'used' => 1], ['cbs_payable' => 13]);
	}

	public function testNothingBeforeTheCollectionIsPosted(): void {
		self::assertFalse(CbsMonthlyPosting::postable('2026-12'));
		self::assertFalse(CbsMonthlyPosting::postable('2027-02'));
		self::assertTrue(CbsMonthlyPosting::postable('2027-03'));
		self::assertTrue(CbsMonthlyPosting::postable('2027-01', '2027-01'));
		self::assertFalse(CbsMonthlyPosting::postable('2027-03', '2027-04'));
	}

	public function testStartOfTheCollection(): void {
		self::assertSame('2027-03', CbsMonthlyPosting::start(''));
		self::assertSame('2027-04', CbsMonthlyPosting::start('2027-04'));
		self::assertSame('2027-01', CbsMonthlyPosting::start(' 2027-01 '));
		self::assertSame('2027-03', CbsMonthlyPosting::start('2027-13'));
		self::assertSame('2027-03', CbsMonthlyPosting::start('March'));
	}

	public function testInvalidPeriodRefused(): void {
		$this->expectExceptionObject(new DomainException('invalid_month'));
		CbsMonthlyPosting::postable('2027-13');
	}

	public function testHashFollowsTheJournals(): void {
		$a = CbsMonthlyPosting::journals('2027-01', ['appropriated' => 100, 'used' => 0], self::ACCOUNTS);
		$b = CbsMonthlyPosting::journals('2027-01', ['appropriated' => 101, 'used' => 0], self::ACCOUNTS);
		self::assertSame(CbsMonthlyPosting::hash($a), CbsMonthlyPosting::hash($a));
		self::assertNotSame(CbsMonthlyPosting::hash($a), CbsMonthlyPosting::hash($b));
		self::assertSame(64, strlen(CbsMonthlyPosting::hash($a)));
	}

	public function testRolesAreAccountsOfTheBrazilianChart(): void {
		foreach (CbsMonthlyPosting::ROLES as $role) {
			self::assertArrayHasKey($role, BrazilianChart::taxRoles());
		}
	}
}
