<?php
/**
 * SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\LibreFinanceBrAccounting\Domain\Cbs;

use DomainException;

/**
 * Reads a result file of the CBS assisted assessment API into flat items,
 * one per debit, credit or payment composition line. Each item has a stable
 * key, so that the incremental files (changes since the last completed
 * request) replace the earlier version of the same item.
 *
 * Amounts are integer cents: `amount` is the assessed value (debits and
 * credits) or the principal (payments), `balance` the outstanding debit,
 * the unused credit balance or the total paid.
 */
final class CbsResultFile {
	public const MAX_BYTES = 33554432;

	/**
	 * @return array{ni: string, generatedAt: string, items: list<array{key: string, period: string,
	 *         amount: int, balance: int, origin: ?int, document: ?int, documentKey: ?string,
	 *         date: ?string, data: array<string, mixed>}>}
	 * @throws DomainException invalid_cbs_kind, invalid_cbs_file
	 */
	public static function parse(string $kind, string $json): array {
		$kind = CbsQuery::kind($kind);
		if (strlen($json) > self::MAX_BYTES) {
			throw new DomainException('invalid_cbs_file');
		}
		try {
			$file = json_decode($json, true, 32, JSON_THROW_ON_ERROR);
		} catch (\JsonException) {
			throw new DomainException('invalid_cbs_file');
		}
		if (!is_array($file) || !is_array($file['apuracao'] ?? null)) {
			throw new DomainException('invalid_cbs_file');
		}
		$items = [];
		foreach ($file['apuracao'] as $group) {
			if (!is_array($group)) {
				throw new DomainException('invalid_cbs_file');
			}
			foreach (match ($kind) {
				'debitos', 'creditos' => self::documents($kind, $group),
				default => self::payments($group),
			} as $item) {
				// A later line for the same key in one file wins, as in the incremental files.
				$items[$item['key']] = $item;
			}
		}
		return [
			'ni' => is_string($file['ni'] ?? null) ? $file['ni'] : '',
			'generatedAt' => is_string($file['geradoEm'] ?? null) ? $file['geradoEm'] : '',
			'items' => array_values($items),
		];
	}

	/**
	 * @param array<mixed> $group
	 * @return list<array{key: string, period: string, amount: int, balance: int, origin: ?int, document: ?int,
	 *         documentKey: ?string, date: ?string, data: array<string, mixed>}>
	 */
	private static function documents(string $kind, array $group): array {
		$period = self::period($group['pa'] ?? null);
		$lines = $group[$kind] ?? null;
		if (!is_array($lines)) {
			throw new DomainException('invalid_cbs_file');
		}
		$items = [];
		foreach ($lines as $line) {
			if (!is_array($line) || !is_array($line['cbs'] ?? null)) {
				throw new DomainException('invalid_cbs_file');
			}
			$origin = self::intOrNull($line['origem'] ?? null);
			$document = self::intOrNull($line['documento'] ?? null);
			$documentKey = is_string($line['chave'] ?? null) && $line['chave'] !== '' ? $line['chave'] : null;
			$cbs = $line['cbs'];
			$balance = $kind === 'debitos'
				? self::cents($cbs['saldoDevedor'] ?? 0)
				: self::cents($cbs['apropriacao']['utilizacao']['naoUtilizado']['saldoCredor'] ?? 0);
			$identity = $documentKey ?? ('emissao:' . (is_string($line['emissao'] ?? null) ? $line['emissao'] : ''));
			$items[] = [
				'key' => self::key([$period, (string)$origin, (string)$document, $identity]),
				'period' => $period,
				'amount' => self::cents($cbs['apurado'] ?? 0),
				'balance' => $balance,
				'origin' => $origin,
				'document' => $document,
				'documentKey' => $documentKey,
				'date' => is_string($line['emissao'] ?? null) ? $line['emissao'] : null,
				'data' => $line,
			];
		}
		return $items;
	}

	/**
	 * @param array<mixed> $group
	 * @return list<array{key: string, period: string, amount: int, balance: int, origin: ?int, document: ?int,
	 *         documentKey: ?string, date: ?string, data: array<string, mixed>}>
	 */
	private static function payments(array $group): array {
		$date = $group['dataArrecadacao'] ?? null;
		if (!is_string($date) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1 || !is_array($group['pagamentos'] ?? null)) {
			throw new DomainException('invalid_cbs_file');
		}
		$items = [];
		foreach ($group['pagamentos'] as $payment) {
			if (!is_array($payment) || !is_string($payment['numeroDARF'] ?? null) || !is_array($payment['composicao'] ?? null)) {
				throw new DomainException('invalid_cbs_file');
			}
			foreach ($payment['composicao'] as $line) {
				if (!is_array($line)) {
					throw new DomainException('invalid_cbs_file');
				}
				$documentKey = is_string($line['chaveDFE'] ?? null) && $line['chaveDFE'] !== '' ? $line['chaveDFE'] : null;
				$items[] = [
					'key' => self::key([$payment['numeroDARF'], (string)self::intOrNull($line['sequencial'] ?? null)]),
					'period' => self::period($line['pa'] ?? null),
					'amount' => self::cents($line['principal'] ?? 0),
					'balance' => self::cents($line['total'] ?? 0),
					'origin' => self::intOrNull($payment['tipo'] ?? null),
					'document' => null,
					'documentKey' => $documentKey,
					'date' => $date,
					'data' => ['numeroDARF' => $payment['numeroDARF'], 'tipo' => $payment['tipo'] ?? null] + $line,
				];
			}
		}
		return $items;
	}

	/** "MM/AAAA" to "AAAA-MM". */
	public static function period(mixed $value): string {
		if (!is_string($value) || preg_match('/^(0[1-9]|1[0-2])\/(\d{4})$/', $value, $m) !== 1) {
			throw new DomainException('invalid_cbs_file');
		}
		return $m[2] . '-' . $m[1];
	}

	/** A decimal amount of the file (number or numeric string, 2 places) in cents. */
	public static function cents(mixed $value): int {
		if (is_int($value)) {
			return $value * 100;
		}
		if (is_float($value)) {
			$value = number_format($value, 2, '.', '');
		}
		if (!is_string($value) || preg_match('/^(-?)(\d{1,16})(?:\.(\d{1,2}))?$/', $value, $m) !== 1) {
			throw new DomainException('invalid_cbs_file');
		}
		$cents = (int)$m[2] * 100 + (int)str_pad($m[3] ?? '', 2, '0');
		return $m[1] === '-' ? -$cents : $cents;
	}

	private static function intOrNull(mixed $value): ?int {
		return is_int($value) ? $value : (is_string($value) && ctype_digit($value) ? (int)$value : null);
	}

	/** @param list<string> $parts */
	private static function key(array $parts): string {
		return hash('sha256', implode("\x1f", $parts));
	}
}
