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
 * Legal deadlines of the federal obligations of a company, from its fiscal
 * profile. Pure: the rules are the table below, each with the norm it comes
 * from, so a change of deadline is a change of one row and its test.
 *
 * Rule fields: periodicity (monthly, quarterly, annual), the regimes it
 * applies to, whether only cooperatives, the first and last period it
 * applies to (Y-m of the period's first month, null for open) and the due
 * rule: [kind, months after the end of the period, value], where kind is
 * day-next (that day, or the next business day), day-previous (that day, or
 * the previous business day), nth (n-th business day), last (last business
 * day) or day (that calendar day, no adjustment).
 *
 * An MEI has only its own rules (das_mei, dasn_simei), from its opening on.
 *
 * Deadlines checked on 21/12/2026 (MEI: 29/12/2026). Not covered yet: Simples
 * Nacional (PGDAS-D/DAS), an MEI with employees, CBS/IBS after October 2027, state and municipal
 * obligations, payment deadlines of the federal taxes.
 */
final class ObligationCalendar {
	public const MAX_MONTHS = 24;

	private const MEI = ['mei'];
	/** Every regime but the MEI, which has no part in the obligations of the others. */
	private const ALL = ['simples_nacional', 'lucro_presumido', 'lucro_real'];
	private const NOT_SIMPLES = ['lucro_presumido', 'lucro_real'];

	/**
	 * @var array<string, array{name: string, periodicity: string, regimes: list<string>, cooperativeOnly: bool,
	 *     from: ?string, to: ?string, due: array{string, int, int}, source: string}>
	 */
	private const RULES = [
		'das_mei' => ['name' => 'DAS-MEI (pagamento mensal)', 'periodicity' => 'monthly', 'regimes' => self::MEI,
			'cooperativeOnly' => false, 'from' => null, 'to' => null, 'due' => ['day-next', 1, 20],
			'source' => 'Resolução CGSN 140/2018, art. 40 (Manual do PGMEI, 19/11/2025)'],
		'dasn_simei' => ['name' => 'DASN-SIMEI (declaração anual do MEI)', 'periodicity' => 'annual',
			'regimes' => self::MEI, 'cooperativeOnly' => false, 'from' => null, 'to' => null,
			'due' => ['day', 5, 31], 'source' => 'Resolução CGSN 140/2018, art. 109'],
		'efd_reinf' => ['name' => 'EFD-Reinf', 'periodicity' => 'monthly', 'regimes' => self::ALL,
			'cooperativeOnly' => false, 'from' => null, 'to' => null, 'due' => ['day-next', 1, 15],
			'source' => 'IN RFB 2.043/2021, art. 6º (redação da IN RFB 2.163/2023)'],
		'dctfweb' => ['name' => 'DCTFWeb', 'periodicity' => 'monthly', 'regimes' => self::ALL,
			'cooperativeOnly' => false, 'from' => null, 'to' => null, 'due' => ['last', 1, 0],
			'source' => 'IN RFB 2.237/2024 (redação da IN RFB 2.248/2025)'],
		'efd_contribuicoes' => ['name' => 'EFD-Contribuições', 'periodicity' => 'monthly',
			'regimes' => self::NOT_SIMPLES, 'cooperativeOnly' => false, 'from' => null, 'to' => null,
			'due' => ['nth', 2, 10], 'source' => 'IN RFB 1.252/2012, art. 7º'],
		'irpj_csll_presumido' => ['name' => 'IRPJ e CSLL trimestrais (lucro presumido)', 'periodicity' => 'quarterly',
			'regimes' => ['lucro_presumido'], 'cooperativeOnly' => false, 'from' => null, 'to' => null,
			'due' => ['last', 1, 0], 'source' => 'Lei 9.430/1996, arts. 5º e 25'],
		'ecd' => ['name' => 'ECD (escrituração contábil digital)', 'periodicity' => 'annual',
			'regimes' => self::NOT_SIMPLES, 'cooperativeOnly' => false, 'from' => null, 'to' => null,
			'due' => ['last', 5, 0], 'source' => 'IN RFB 2.003/2021, art. 5º'],
		'ecf' => ['name' => 'ECF (escrituração contábil fiscal)', 'periodicity' => 'annual',
			'regimes' => self::NOT_SIMPLES, 'cooperativeOnly' => false, 'from' => null, 'to' => null,
			'due' => ['last', 7, 0], 'source' => 'IN RFB 2.004/2021, art. 3º'],
		'cbs_estimate' => ['name' => 'CBS: pagamento do valor estimado', 'periodicity' => 'monthly',
			'regimes' => self::NOT_SIMPLES, 'cooperativeOnly' => false, 'from' => '2027-01', 'to' => '2027-10',
			'due' => ['last', 1, 0], 'source' => 'Ato Conjunto RFB/CGIBS 15/2026'],
		'cbs_balance_early' => ['name' => 'CBS: pagamento do saldo', 'periodicity' => 'monthly',
			'regimes' => self::NOT_SIMPLES, 'cooperativeOnly' => false, 'from' => '2027-01', 'to' => '2027-05',
			'due' => ['last', 2, 0], 'source' => 'Ato Conjunto RFB/CGIBS 15/2026'],
		'cbs_balance' => ['name' => 'CBS: pagamento do saldo', 'periodicity' => 'monthly',
			'regimes' => self::NOT_SIMPLES, 'cooperativeOnly' => false, 'from' => '2027-06', 'to' => '2027-10',
			'due' => ['day-previous', 2, 15], 'source' => 'Ato Conjunto RFB/CGIBS 15/2026'],
		'ibs_estimate' => ['name' => 'IBS: pagamento do valor estimado', 'periodicity' => 'monthly',
			'regimes' => self::NOT_SIMPLES, 'cooperativeOnly' => false, 'from' => '2027-04', 'to' => '2027-10',
			'due' => ['last', 1, 0], 'source' => 'Ato Conjunto RFB/CGIBS 15/2026'],
		'ibs_balance_q1' => ['name' => 'IBS: pagamento do saldo', 'periodicity' => 'monthly',
			'regimes' => self::NOT_SIMPLES, 'cooperativeOnly' => false, 'from' => '2027-01', 'to' => '2027-03',
			'due' => ['last-of', 2027, 4], 'source' => 'Ato Conjunto RFB/CGIBS 15/2026'],
		'ibs_balance_early' => ['name' => 'IBS: pagamento do saldo', 'periodicity' => 'monthly',
			'regimes' => self::NOT_SIMPLES, 'cooperativeOnly' => false, 'from' => '2027-04', 'to' => '2027-05',
			'due' => ['last', 2, 0], 'source' => 'Ato Conjunto RFB/CGIBS 15/2026'],
		'ibs_balance' => ['name' => 'IBS: pagamento do saldo', 'periodicity' => 'monthly',
			'regimes' => self::NOT_SIMPLES, 'cooperativeOnly' => false, 'from' => '2027-06', 'to' => '2027-10',
			'due' => ['day-previous', 2, 15], 'source' => 'Ato Conjunto RFB/CGIBS 15/2026'],
		'cooperative_regime_option' => ['name' => 'Opção pelo regime específico das cooperativas (CBS/IBS) para o ano seguinte',
			'periodicity' => 'annual', 'regimes' => self::ALL, 'cooperativeOnly' => true, 'from' => '2026-01', 'to' => null,
			'due' => ['day', -2, 31], 'source' => 'LC 214/2025, arts. 271 e 272 (opção de 1º de setembro a 31 de outubro)'],
	];

	/**
	 * Obligations due from the first day of $from to the last day of $to
	 * (both Y-m), ordered by due date then id. With $collectionStart (Y-m),
	 * the CBS and IBS deadlines of earlier periods are left out: nothing is
	 * collected before it. With $openedOn (Y-m-d), the periods that ended
	 * before the company opened are left out.
	 *
	 * @return list<array{id: string, name: string, period: string, dueDate: string, source: string}>
	 * @throws DomainException invalid_month, invalid_range, range_too_long
	 */
	public static function between(string $taxRegime, bool $cooperative, string $from, string $to,
		?string $collectionStart = null, ?string $openedOn = null): array {
		$start = self::month($from);
		$end = self::month($to)->modify('last day of this month');
		if ($end < $start) {
			throw new DomainException('invalid_range');
		}
		if (self::months($start, $end) > self::MAX_MONTHS) {
			throw new DomainException('range_too_long');
		}
		$items = [];
		foreach (self::RULES as $id => $rule) {
			if (!in_array($taxRegime, $rule['regimes'], true) || ($rule['cooperativeOnly'] && !$cooperative)) {
				continue;
			}
			$length = ['monthly' => 1, 'quarterly' => 3, 'annual' => 12][$rule['periodicity']];
			// Periods that can fall due in the range: the longest rule is due 7 months after a year.
			$period = $start->modify('-20 months');
			$period = $period->setDate((int)$period->format('Y'),
				intdiv((int)$period->format('n') - 1, $length) * $length + 1, 1);
			while ($period <= $end) {
				$key = $period->format('Y-m');
				$collected = $collectionStart === null || !preg_match('/^(cbs|ibs)_/', $id) || $key >= $collectionStart;
				$lastMonth = $period->modify('+' . ($length - 1) . ' months');
				$open = $openedOn === null || $lastMonth->format('Y-m') >= substr($openedOn, 0, 7);
				if ($collected && $open && ($rule['from'] === null || $key >= $rule['from']) && ($rule['to'] === null || $key <= $rule['to'])) {
					$due = self::due($rule['due'], $lastMonth);
					if ($due >= $start && $due <= $end) {
						$items[] = ['id' => $id, 'name' => $rule['name'], 'period' => self::label($period, $length),
							'dueDate' => $due->format('Y-m-d'), 'source' => $rule['source']];
					}
				}
				$period = $period->modify('+' . $length . ' months');
			}
		}
		usort($items, static fn (array $x, array $y): int => [$x['dueDate'], $x['id'], $x['period']]
			<=> [$y['dueDate'], $y['id'], $y['period']]);
		return $items;
	}

	/** @return list<string> */
	public static function ids(): array {
		return array_keys(self::RULES);
	}

	/** @param array{string, int, int} $rule */
	private static function due(array $rule, DateTimeImmutable $lastMonth): DateTimeImmutable {
		[$kind, $after, $value] = $rule;
		if ($kind === 'last-of') {
			return BusinessDays::last($after, $value);
		}
		$month = $lastMonth->modify('first day of this month')->modify(($after >= 0 ? '+' : '') . $after . ' months');
		$year = (int)$month->format('Y');
		$number = (int)$month->format('n');
		return match ($kind) {
			'last' => BusinessDays::last($year, $number),
			'nth' => BusinessDays::nth($year, $number, $value),
			'day-next' => BusinessDays::onOrAfter($month->setDate($year, $number, $value)),
			'day-previous' => BusinessDays::onOrBefore($month->setDate($year, $number, $value)),
			default => $month->setDate($year, $number, $value),
		};
	}

	private static function label(DateTimeImmutable $period, int $length): string {
		return match ($length) {
			1 => $period->format('Y-m'),
			3 => $period->format('Y') . '-T' . intdiv((int)$period->format('n') + 2, 3),
			default => $period->format('Y'),
		};
	}

	private static function month(string $ym): DateTimeImmutable {
		if (preg_match('/^(19|20)[0-9]{2}-(0[1-9]|1[0-2])$/D', $ym) !== 1) {
			throw new DomainException('invalid_month');
		}
		return BusinessDays::date($ym . '-01');
	}

	private static function months(DateTimeImmutable $start, DateTimeImmutable $end): int {
		return ((int)$end->format('Y') - (int)$start->format('Y')) * 12
			+ (int)$end->format('n') - (int)$start->format('n') + 1;
	}
}
