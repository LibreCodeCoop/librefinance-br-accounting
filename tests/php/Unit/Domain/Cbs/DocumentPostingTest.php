<?php
/**
 * SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\LibreFinanceBrAccounting\Tests\Unit\Domain\Cbs;

use DomainException;
use OCA\LibreFinanceBrAccounting\Domain\BrazilianChart;
use OCA\LibreFinanceBrAccounting\Domain\Cbs\DocumentPosting;
use PHPUnit\Framework\TestCase;

final class DocumentPostingTest extends TestCase {
	private const CNPJ = '11222333000181';
	private const ACCOUNTS = ['sales_tax' => 21, 'cbs_payable' => 22, 'ibs_payable' => 23];

	/** @param list<array<string, mixed>> $taxes */
	private static function document(array $taxes, string $status = 'authorized', string $competence = '2027-03-10'): array {
		return ['key' => 'K1', 'direction' => 'outbound', 'status' => $status, 'number' => '123', 'competence' => $competence,
			'issuerTaxId' => self::CNPJ, 'taxes' => $taxes];
	}

	private static function tax(string $name, int $amount, bool $withheld = false): array {
		return ['tax' => $name, 'amountMinor' => $amount, 'withheld' => $withheld];
	}

	public function testCbsAndIbsGoFromTheRevenueDeductionToThePayables(): void {
		$journal = DocumentPosting::journal(self::document([self::tax('ISS', 500), self::tax('CBS', 900),
			self::tax('IBS_UF', 70), self::tax('IBS_MUN', 30)]), self::CNPJ, self::ACCOUNTS);
		self::assertSame([
			'date' => '2027-03-10',
			'description' => 'NFS-e 123: CBS e IBS a recolher',
			'reference' => 'NFS-e 123',
			'lines' => [['accountId' => 21, 'debitMinor' => 1000], ['accountId' => 22, 'creditMinor' => 900],
				['accountId' => 23, 'creditMinor' => 100]],
		], $journal);
	}

	public function testWithheldTaxesAreLeftOut(): void {
		self::assertSame(['cbs' => 0, 'ibs' => 40], DocumentPosting::taxes(self::document([self::tax('CBS', 900, true), self::tax('IBS', 40)])));
	}

	public function testOnlyAuthorizedDocumentsOfTheCompanyFromTheCollectionPost(): void {
		$taxes = [self::tax('CBS', 900)];
		self::assertNull(DocumentPosting::journal(self::document($taxes, 'cancelled'), self::CNPJ, self::ACCOUNTS));
		self::assertNull(DocumentPosting::journal(self::document($taxes, 'replaced'), self::CNPJ, self::ACCOUNTS));
		self::assertNull(DocumentPosting::journal(self::document($taxes, 'authorized', '2026-12-31'), self::CNPJ, self::ACCOUNTS));
		self::assertNull(DocumentPosting::journal(self::document($taxes, 'authorized', '2027-02-28'), self::CNPJ, self::ACCOUNTS));
		self::assertNotNull(DocumentPosting::journal(self::document($taxes, 'authorized', '2027-02-28'), self::CNPJ,
			self::ACCOUNTS, '2027-02'));
		self::assertNull(DocumentPosting::journal(self::document($taxes), self::CNPJ, self::ACCOUNTS, '2027-04'));
		self::assertNull(DocumentPosting::journal(self::document($taxes), '99888777000166', self::ACCOUNTS));
		self::assertNull(DocumentPosting::journal([...self::document($taxes), 'direction' => 'inbound'], self::CNPJ, self::ACCOUNTS));
		self::assertNull(DocumentPosting::journal(self::document([self::tax('ISS', 500)]), self::CNPJ, self::ACCOUNTS));
	}

	public function testAccountsAreNeededOnlyWhenThereIsTax(): void {
		self::assertNull(DocumentPosting::journal(self::document([]), self::CNPJ, []));
		$this->expectExceptionObject(new DomainException('posting_accounts_missing'));
		DocumentPosting::journal(self::document([self::tax('CBS', 1)]), self::CNPJ, ['sales_tax' => 21]);
	}

	public function testRolesAreAccountsOfTheBrazilianChart(): void {
		foreach (DocumentPosting::ROLES as $role) {
			self::assertArrayHasKey($role, BrazilianChart::taxRoles());
		}
	}
}
