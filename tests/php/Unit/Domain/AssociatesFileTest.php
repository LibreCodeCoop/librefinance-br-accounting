<?php
/**
 * SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\LibreFinanceBrAccounting\Tests\Unit\Domain;

use OCA\LibreFinanceBrAccounting\Domain\AssociatesFile;
use OCA\LibreFinanceBrAccounting\Domain\TaxId;
use PHPUnit\Framework\TestCase;

final class AssociatesFileTest extends TestCase {
	public function testTaxIds(): void {
		self::assertSame('52998224725', TaxId::normalize('529.982.247-25'));
		self::assertSame('11222333000181', TaxId::normalize('11.222.333/0001-81'));
		// Official example of the alphanumeric CNPJ (Receita Federal, from July 2026).
		self::assertSame('12ABC34501DE35', TaxId::normalize('12.abc.345/01de-35'));
		foreach (['52998224724', '11111111111', '11222333000182', '00000000000000', '12ABC34501DE34', '1234',
			'5299822472A'] as $invalid) {
			self::assertNull(TaxId::normalize($invalid), $invalid);
		}
	}

	public function testFileOfTheActiveAssociates(): void {
		$file = AssociatesFile::build([
			['id' => 1, 'taxId' => '52998224725', 'admittedOn' => '2015-03-02', 'leftOn' => null],
			['id' => 2, 'taxId' => '11222333000181', 'admittedOn' => '2020-01-15', 'leftOn' => '2027-06-30'],
			['id' => 3, 'taxId' => '39053344705', 'admittedOn' => '2019-07-01', 'leftOn' => '2026-08-31'],
		], '2026-10-01');
		self::assertSame(2, $file['count']);
		self::assertSame("REG001;11222333000181;15012020\r\nREG001;52998224725;02032015\r\nREG099;000002\r\n",
			$file['content']);
	}

	public function testProblemsAreListedBeforeTheFile(): void {
		$problems = AssociatesFile::problems([
			['id' => 1, 'taxId' => '52998224725', 'admittedOn' => null, 'leftOn' => null],
			['id' => 2, 'taxId' => '52998224725', 'admittedOn' => '2020-01-01', 'leftOn' => null],
			['id' => 3, 'taxId' => '52998224724', 'admittedOn' => '2020-01-01', 'leftOn' => null],
			['id' => 4, 'taxId' => '11222333000181', 'admittedOn' => '2026-11-01', 'leftOn' => null],
			['id' => 5, 'taxId' => '52998224724', 'admittedOn' => null, 'leftOn' => '2026-01-01'],
		], '2026-10-01');
		self::assertSame([
			['id' => 1, 'problem' => 'missing_admission_date'],
			['id' => 2, 'problem' => 'duplicate_tax_id'],
			['id' => 3, 'problem' => 'invalid_tax_id'],
			['id' => 4, 'problem' => 'admission_after_reference_date'],
		], $problems);
	}

	public function testEmptyListHasOnlyTheTotal(): void {
		self::assertSame(['content' => "REG099;000000\r\n", 'count' => 0], AssociatesFile::build([], '2026-10-01'));
		self::assertSame([], AssociatesFile::problems([], '2026-10-01'));
	}
}
