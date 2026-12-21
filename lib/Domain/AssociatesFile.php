<?php
/**
 * SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\LibreFinanceBrAccounting\Domain;

use DateTimeImmutable;

/**
 * Associates list of a cooperative for the option for the specific regime of
 * IBS and CBS (LC 214/2025, arts. 271-272), as the Receita Federal guide of
 * the option describes it: a .txt file with ";" separated fields, one REG001
 * record per associate (record type, CPF or CNPJ, admission date DDMMAAAA)
 * and a final REG099 record with the number of REG001 records in 6 digits.
 *
 * The guide does not state padding, line endings or encoding: tax ids are
 * written without punctuation (CPF 11 digits, CNPJ 14 characters), lines end
 * with CRLF and the file is ASCII. The file is uploaded and signed by the
 * cooperative in the government portal; nothing here submits it.
 */
final class AssociatesFile {
	public const MAX_ASSOCIATES = 999999;

	/**
	 * Problems that block the file: invalid tax id, missing or invalid
	 * admission date, admission after the reference date, repeated tax id.
	 * Associates that left on or before the reference date are not listed and
	 * not checked.
	 *
	 * @param list<array{id: int, taxId: string, admittedOn: ?string, leftOn: ?string}> $associates
	 * @return list<array{id: int, problem: string}>
	 */
	public static function problems(array $associates, string $date): array {
		$problems = [];
		$seen = [];
		foreach (self::active($associates, $date) as $associate) {
			$id = $associate['id'];
			if (TaxId::normalize($associate['taxId']) !== $associate['taxId']) {
				$problems[] = ['id' => $id, 'problem' => 'invalid_tax_id'];
			} elseif (isset($seen[$associate['taxId']])) {
				$problems[] = ['id' => $id, 'problem' => 'duplicate_tax_id'];
			}
			$seen[$associate['taxId']] = true;
			$admitted = self::date($associate['admittedOn']);
			if ($admitted === null) {
				$problems[] = ['id' => $id, 'problem' => 'missing_admission_date'];
			} elseif ($admitted->format('Y-m-d') > $date) {
				$problems[] = ['id' => $id, 'problem' => 'admission_after_reference_date'];
			}
		}
		return $problems;
	}

	/**
	 * The file content, for associates without problems (callers check
	 * problems() first), ordered by tax id.
	 *
	 * @param list<array{id: int, taxId: string, admittedOn: ?string, leftOn: ?string}> $associates
	 * @return array{content: string, count: int}
	 */
	public static function build(array $associates, string $date): array {
		$active = self::active($associates, $date);
		usort($active, static fn (array $a, array $b): int => strcmp($a['taxId'], $b['taxId']));
		if (count($active) > self::MAX_ASSOCIATES) {
			throw new \DomainException('too_many_associates');
		}
		$lines = [];
		foreach ($active as $associate) {
			$admitted = self::date($associate['admittedOn']) ?? throw new \DomainException('missing_admission_date');
			$lines[] = 'REG001;' . $associate['taxId'] . ';' . $admitted->format('dmY');
		}
		$lines[] = 'REG099;' . sprintf('%06d', count($active));
		return ['content' => implode("\r\n", $lines) . "\r\n", 'count' => count($active)];
	}

	/**
	 * @param list<array{id: int, taxId: string, admittedOn: ?string, leftOn: ?string}> $associates
	 * @return list<array{id: int, taxId: string, admittedOn: ?string, leftOn: ?string}>
	 */
	private static function active(array $associates, string $date): array {
		return array_values(array_filter($associates,
			static fn (array $a): bool => $a['leftOn'] === null || $a['leftOn'] > $date));
	}

	private static function date(?string $value): ?DateTimeImmutable {
		if ($value === null) {
			return null;
		}
		try {
			return BusinessDays::date($value);
		} catch (\InvalidArgumentException) {
			return null;
		}
	}
}
