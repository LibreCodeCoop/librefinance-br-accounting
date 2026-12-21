<?php
/**
 * SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\LibreFinanceBrAccounting\Domain\Cbs;

use DomainException;

/**
 * Monthly CBS journals of the mixed posting model, built from the credit
 * lines the Receita Federal sent for one assessment period:
 *
 * - credits appropriated in the period: Dr CBS credit appropriated,
 *   Cr recovery of CBS on purchases (the tax leaves the purchase cost);
 * - credits used to settle the period's debits: Dr CBS payable,
 *   Cr CBS credit appropriated.
 *
 * The payable itself is posted per issued document, and payments by the
 * DARF bill, elsewhere. Periods before the start of the collection are
 * informational and post nothing: DEFAULT_START (1 March 2027, STF ADIs
 * 8.053 and 8.071) unless the app setting says otherwise. Pure: no I/O.
 */
final class CbsMonthlyPosting {
	public const DEFAULT_START = '2027-03';
	/** Account roles (BrazilianChart::taxRoles keys) the monthly journals use. */
	public const ROLES = ['cbs_credit_appropriated', 'purchase_credit_recovery', 'cbs_payable'];

	/** @throws DomainException invalid_month */
	public static function period(string $period): string {
		if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period) !== 1) {
			throw new DomainException('invalid_month');
		}
		return $period;
	}

	/** The stored start of the collection (YYYY-MM), or DEFAULT_START when empty or invalid. */
	public static function start(string $stored): string {
		$value = trim($stored);
		return preg_match('/^20[0-9]{2}-(0[1-9]|1[0-2])$/D', $value) === 1 ? $value : self::DEFAULT_START;
	}

	/** Whether the period is on or after $start, the first month of the collection. */
	public static function postable(string $period, string $start = self::DEFAULT_START): bool {
		return strcmp(self::period($period), self::period($start)) >= 0;
	}

	/**
	 * Sums, in cents, of the credits appropriated and used in the period.
	 *
	 * @param list<array<string, mixed>> $credits the lines as the Receita sent them
	 * @return array{appropriated: int, used: int}
	 */
	public static function totals(array $credits): array {
		$appropriated = 0;
		$used = 0;
		foreach ($credits as $line) {
			$appropriation = $line['cbs']['apropriacao'] ?? null;
			if (!is_array($appropriation)) {
				continue;
			}
			$appropriated += CbsResultFile::cents($appropriation['apropriado'] ?? 0);
			$used += CbsResultFile::cents($appropriation['utilizacao']['utilizado'] ?? 0);
		}
		return ['appropriated' => $appropriated, 'used' => $used];
	}

	/**
	 * Journals for the core ledger (FinanceApi::postModuleJournals), dated
	 * on the last day of the period; a zero total gives no journal.
	 *
	 * @param array{appropriated: int, used: int} $totals
	 * @param array<string, int> $accounts account id per role (ROLES)
	 * @return list<array{date: string, description: string, reference: string,
	 *         lines: list<array{accountId: int, debitMinor?: int, creditMinor?: int}>}>
	 * @throws DomainException invalid_month, posting_accounts_missing, invalid_cbs_totals
	 */
	public static function journals(string $period, array $totals, array $accounts): array {
		self::period($period);
		foreach (self::ROLES as $role) {
			if (($accounts[$role] ?? 0) <= 0) {
				throw new DomainException('posting_accounts_missing');
			}
		}
		if ($totals['appropriated'] < 0 || $totals['used'] < 0) {
			throw new DomainException('invalid_cbs_totals');
		}
		$label = substr($period, 5, 2) . '/' . substr($period, 0, 4);
		$date = self::lastDay($period);
		$journals = [];
		if ($totals['appropriated'] > 0) {
			$journals[] = self::journal($date, 'CBS ' . $label . ': créditos apropriados', 'cbs-' . $period . '-apropriados',
				$accounts['cbs_credit_appropriated'], $accounts['purchase_credit_recovery'], $totals['appropriated']);
		}
		if ($totals['used'] > 0) {
			$journals[] = self::journal($date, 'CBS ' . $label . ': créditos utilizados na compensação', 'cbs-' . $period . '-utilizados',
				$accounts['cbs_payable'], $accounts['cbs_credit_appropriated'], $totals['used']);
		}
		return $journals;
	}

	/**
	 * Digest of the journals, so a changed file gives a new posting.
	 *
	 * @param list<array<string, mixed>> $journals
	 */
	public static function hash(array $journals): string {
		return hash('sha256', json_encode($journals, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
	}

	public static function lastDay(string $period): string {
		$first = \DateTimeImmutable::createFromFormat('!Y-m-d', self::period($period) . '-01', new \DateTimeZone('UTC'));
		if ($first === false) {
			throw new DomainException('invalid_month');
		}
		return $first->format('Y-m-t');
	}

	/** @return array{date: string, description: string, reference: string, lines: list<array{accountId: int, debitMinor?: int, creditMinor?: int}>} */
	private static function journal(string $date, string $description, string $reference, int $debit, int $credit, int $amount): array {
		return [
			'date' => $date,
			'description' => $description,
			'reference' => $reference,
			'lines' => [
				['accountId' => $debit, 'debitMinor' => $amount],
				['accountId' => $credit, 'creditMinor' => $amount],
			],
		];
	}
}
