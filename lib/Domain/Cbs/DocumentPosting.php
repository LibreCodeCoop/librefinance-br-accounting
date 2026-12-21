<?php
/**
 * SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\LibreFinanceBrAccounting\Domain\Cbs;

use DomainException;

/**
 * Journal of the CBS and IBS of one issued fiscal document (mixed posting
 * model): the revenue keeps the gross amount and the tax goes to a revenue
 * deduction, Dr CBS e IBS sobre serviços, Cr CBS a recolher and Cr IBS a
 * recolher (IBS_UF plus IBS_MUN). Only authorized outbound documents of the
 * company with competence from the start of the collection on give a journal; a cancelled or
 * replaced one gives none, so its posting is reversed. Pure: no I/O.
 */
final class DocumentPosting {
	/** Account roles (BrazilianChart::taxRoles keys) the document journals use. */
	public const ROLES = ['sales_tax', 'cbs_payable', 'ibs_payable'];
	private const IBS = ['IBS', 'IBS_UF', 'IBS_MUN'];

	/**
	 * CBS and IBS of the document in cents (withheld lines left out: the
	 * acquirer pays those).
	 *
	 * @param array<string, mixed> $document FiscalDocument::toArray()
	 * @return array{cbs: int, ibs: int}
	 */
	public static function taxes(array $document): array {
		$cbs = 0;
		$ibs = 0;
		foreach (is_array($document['taxes'] ?? null) ? $document['taxes'] : [] as $tax) {
			if (!is_array($tax) || ($tax['withheld'] ?? false) === true) {
				continue;
			}
			$amount = (int)($tax['amountMinor'] ?? 0);
			if (($tax['tax'] ?? '') === 'CBS') {
				$cbs += $amount;
			} elseif (in_array($tax['tax'] ?? '', self::IBS, true)) {
				$ibs += $amount;
			}
		}
		return ['cbs' => $cbs, 'ibs' => $ibs];
	}

	/**
	 * The journal of the document, or null when it posts nothing.
	 *
	 * @param array<string, mixed> $document FiscalDocument::toArray()
	 * @param array<string, int> $accounts account id per role (ROLES)
	 * @param string $start first month of the collection (YYYY-MM)
	 * @return array{date: string, description: string, reference: string,
	 *         lines: list<array{accountId: int, debitMinor?: int, creditMinor?: int}>}|null
	 * @throws DomainException posting_accounts_missing
	 */
	public static function journal(array $document, string $companyTaxId, array $accounts,
		string $start = CbsMonthlyPosting::DEFAULT_START): ?array {
		$competence = (string)($document['competence'] ?? '');
		if (($document['direction'] ?? '') !== 'outbound' || ($document['status'] ?? '') !== 'authorized'
			|| ($document['issuerTaxId'] ?? '') !== $companyTaxId
			|| preg_match('/^\d{4}-\d{2}-\d{2}$/', $competence) !== 1
			|| !CbsMonthlyPosting::postable(substr($competence, 0, 7), $start)) {
			return null;
		}
		$taxes = self::taxes($document);
		if ($taxes['cbs'] + $taxes['ibs'] <= 0) {
			return null;
		}
		foreach (self::ROLES as $role) {
			if (($accounts[$role] ?? 0) <= 0) {
				throw new DomainException('posting_accounts_missing');
			}
		}
		$number = mb_substr((string)($document['number'] ?? ''), 0, 64);
		$lines = [['accountId' => $accounts['sales_tax'], 'debitMinor' => $taxes['cbs'] + $taxes['ibs']]];
		if ($taxes['cbs'] > 0) {
			$lines[] = ['accountId' => $accounts['cbs_payable'], 'creditMinor' => $taxes['cbs']];
		}
		if ($taxes['ibs'] > 0) {
			$lines[] = ['accountId' => $accounts['ibs_payable'], 'creditMinor' => $taxes['ibs']];
		}
		return [
			'date' => $competence,
			'description' => 'NFS-e ' . $number . ': CBS e IBS a recolher',
			'reference' => 'NFS-e ' . $number,
			'lines' => $lines,
		];
	}
}
