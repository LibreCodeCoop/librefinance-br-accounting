<?php
/**
 * SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\LibreFinanceBrAccounting\Domain;

use DateTimeImmutable;
use DomainException;

/**
 * Rules of a company's fiscal profile, without storage.
 *
 * - taxRegime: mei, simples_nacional, lucro_presumido or lucro_real.
 * - meiOpenedOn and meiCargo: only for an MEI, whose revenue limit depends on
 *   the opening date (required) and on being a cargo carrier.
 * - cooperative: whether the company is a cooperative (Lei 5.764/1971).
 * - cooperativeRegimeYear: first calendar year of the cooperative specific
 *   regime of CBS/IBS (LC 214/2025, arts. 271-272), opted between 1 September
 *   and 31 October of the year before; only for cooperatives, 2026 or later.
 * - environment: restricted (the government's test environment, default) or
 *   production, which the administrator must allow first.
 */
final class FiscalProfile {
	public const TAX_REGIMES = ['mei', 'simples_nacional', 'lucro_presumido', 'lucro_real'];
	public const ENVIRONMENTS = ['restricted', 'production'];
	public const FIRST_REGIME_YEAR = 2026;
	public const LAST_REGIME_YEAR = 2100;

	/**
	 * @return array{taxRegime: string, cooperative: bool, cooperativeRegimeYear: ?int, environment: string,
	 *     meiOpenedOn: ?string, meiCargo: bool}
	 * @throws DomainException invalid_tax_regime, invalid_cooperative_regime_year,
	 *         cooperative_regime_requires_cooperative, invalid_environment, production_unavailable,
	 *         mei_cooperative, invalid_mei_opening
	 */
	public static function normalize(string $taxRegime, bool $cooperative, ?int $cooperativeRegimeYear,
		string $environment, bool $productionAllowed, ?string $meiOpenedOn = null, bool $meiCargo = false): array {
		if (!in_array($taxRegime, self::TAX_REGIMES, true)) {
			throw new DomainException('invalid_tax_regime');
		}
		$mei = $taxRegime === 'mei';
		if ($mei) {
			// An MEI is an individual entrepreneur (LC 123/2006, art. 18-A, § 1º): never a cooperative.
			if ($cooperative) {
				throw new DomainException('mei_cooperative');
			}
			$opened = DateTimeImmutable::createFromFormat('!Y-m-d', (string)$meiOpenedOn);
			if ($opened === false || $opened->format('Y-m-d') !== $meiOpenedOn || $meiOpenedOn < '1900-01-01') {
				throw new DomainException('invalid_mei_opening');
			}
		}
		if ($cooperativeRegimeYear !== null) {
			if (!$cooperative) {
				throw new DomainException('cooperative_regime_requires_cooperative');
			}
			if ($cooperativeRegimeYear < self::FIRST_REGIME_YEAR || $cooperativeRegimeYear > self::LAST_REGIME_YEAR) {
				throw new DomainException('invalid_cooperative_regime_year');
			}
		}
		if (!in_array($environment, self::ENVIRONMENTS, true)) {
			throw new DomainException('invalid_environment');
		}
		if ($environment === 'production' && !$productionAllowed) {
			throw new DomainException('production_unavailable');
		}
		return [
			'taxRegime' => $taxRegime,
			'cooperative' => $cooperative,
			'cooperativeRegimeYear' => $cooperativeRegimeYear,
			'environment' => $environment,
			'meiOpenedOn' => $mei ? $meiOpenedOn : null,
			'meiCargo' => $mei && $meiCargo,
		];
	}
}
