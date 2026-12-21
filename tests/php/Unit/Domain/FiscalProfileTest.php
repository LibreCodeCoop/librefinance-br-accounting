<?php
/**
 * SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\LibreFinanceBrAccounting\Tests\Unit\Domain;

use DomainException;
use OCA\LibreFinanceBrAccounting\Domain\FiscalProfile;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FiscalProfileTest extends TestCase {
	public function testACooperativeProfileInTheRestrictedEnvironment(): void {
		self::assertSame([
			'taxRegime' => 'lucro_presumido',
			'cooperative' => true,
			'cooperativeRegimeYear' => 2027,
			'environment' => 'restricted',
		], FiscalProfile::normalize('lucro_presumido', true, 2027, 'restricted', false));
	}

	public function testProductionOnlyWhenTheAdministratorAllowsIt(): void {
		self::assertSame('production',
			FiscalProfile::normalize('lucro_real', false, null, 'production', true)['environment']);
		$this->expectExceptionObject(new DomainException('production_unavailable'));
		FiscalProfile::normalize('lucro_real', false, null, 'production', false);
	}

	/** @return array<string, array{string, bool, ?int, string, string}> */
	public static function invalid(): array {
		return [
			'unknown regime' => ['mei', false, null, 'restricted', 'invalid_tax_regime'],
			'regime case' => ['Lucro_Real', false, null, 'restricted', 'invalid_tax_regime'],
			'regime year without cooperative' => ['lucro_real', false, 2027, 'restricted',
				'cooperative_regime_requires_cooperative'],
			'year before the reform' => ['lucro_real', true, 2025, 'restricted', 'invalid_cooperative_regime_year'],
			'year far ahead' => ['lucro_real', true, 2101, 'restricted', 'invalid_cooperative_regime_year'],
			'unknown environment' => ['lucro_real', false, null, 'homologation', 'invalid_environment'],
		];
	}

	#[DataProvider('invalid')]
	public function testInvalidProfilesAreRefused(string $regime, bool $cooperative, ?int $year, string $environment,
		string $error): void {
		$this->expectExceptionObject(new DomainException($error));
		FiscalProfile::normalize($regime, $cooperative, $year, $environment, true);
	}
}
