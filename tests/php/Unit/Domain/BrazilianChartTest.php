<?php
/**
 * SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\LibreFinanceBrAccounting\Tests\Unit\Domain;

use OCA\LibreFinanceBrAccounting\Domain\BrazilianChart;
use PHPUnit\Framework\TestCase;

final class BrazilianChartTest extends TestCase {
	public function testAccountsFollowTheCoreTemplateRules(): void {
		$accounts = BrazilianChart::accounts();
		self::assertLessThanOrEqual(500, count($accounts));
		$byCode = [];
		foreach ($accounts as $account) {
			self::assertMatchesRegularExpression('/^[A-Z0-9_-]{1,32}$/', $account['code']);
			self::assertStringStartsWith('BR-', $account['code']);
			self::assertArrayNotHasKey($account['code'], $byCode, 'duplicated ' . $account['code']);
			self::assertContains($account['class'], ['asset', 'liability', 'equity', 'revenue', 'expense']);
			self::assertContains($account['kind'], ['group', 'leaf']);
			self::assertNotSame('', trim($account['name']));
			if ($account['parent'] !== null) {
				self::assertArrayHasKey($account['parent'], $byCode, 'parent before child: ' . $account['code']);
				self::assertSame('group', $byCode[$account['parent']]['kind']);
				self::assertSame($byCode[$account['parent']]['class'], $account['class'], 'class of ' . $account['code']);
			}
			$byCode[$account['code']] = $account;
		}
		foreach (['BR-1', 'BR-2', 'BR-3', 'BR-4', 'BR-5'] as $root) {
			self::assertNull($byCode[$root]['parent']);
		}
	}

	public function testTaxRolesPointToLeafAccountsOfTheRightClass(): void {
		$byCode = array_column(BrazilianChart::accounts(), null, 'code');
		$expected = [
			'cbs_payable' => 'liability', 'ibs_payable' => 'liability', 'acquirer_payable' => 'liability',
			'cbs_credit_to_appropriate' => 'asset', 'cbs_credit_appropriated' => 'asset',
			'ibs_credit_to_appropriate' => 'asset', 'ibs_credit_appropriated' => 'asset',
			'refund_requested' => 'asset', 'non_recoverable' => 'expense', 'purchase_credit_recovery' => 'expense', 'sales_tax' => 'expense',
		];
		self::assertEqualsCanonicalizing(array_keys($expected), array_keys(BrazilianChart::taxRoles()));
		foreach (BrazilianChart::taxRoles() as $role => $code) {
			self::assertArrayHasKey($code, $byCode, $role);
			self::assertSame('leaf', $byCode[$code]['kind'], $role);
			self::assertSame($expected[$role], $byCode[$code]['class'], $role);
		}
	}
}
