<?php
/**
 * SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\LibreFinanceBrAccounting\Domain;

use DomainException;

/**
 * The few fields of a public CNPJ record this app shows, taken from the
 * answer of a service that follows the format of Minha Receita. Everything
 * else in the answer is dropped here: the partners, the legal
 * representative, the phones and the e-mail never leave this class. Pure.
 */
final class CnpjRecord {
	/** Longest text of each target field in the LibreFinance core. */
	private const NAME = 160;
	private const LINE = 255;

	/**
	 * @return array{cnpj: string, legalName: string, tradeName: ?string, status: ?string, statusDate: ?string,
	 *     activityCode: ?string, activity: ?string,
	 *     address: array{line1: ?string, line2: ?string, city: ?string, region: ?string, postalCode: ?string}}
	 * @throws DomainException cnpj_lookup_invalid
	 */
	public static function fromAnswer(string $body, string $cnpj): array {
		$data = json_decode($body, true);
		if (!is_array($data)) {
			throw new DomainException('cnpj_lookup_invalid');
		}
		$answered = strtoupper((string)preg_replace('/[\s.\/-]/', '', (string)self::text($data['cnpj'] ?? null, 32)));
		$name = self::withoutCpf(self::text($data['razao_social'] ?? null, self::NAME));
		if ($answered !== $cnpj || $name === null) {
			throw new DomainException('cnpj_lookup_invalid');
		}
		$street = self::join(' ', $data['descricao_tipo_de_logradouro'] ?? null, $data['logradouro'] ?? null);
		$date = self::text($data['data_situacao_cadastral'] ?? null, 10);
		$code = $data['cnae_fiscal'] ?? null;
		$region = self::text($data['uf'] ?? null, 2);
		return [
			'cnpj' => $cnpj,
			'legalName' => $name,
			'tradeName' => self::withoutCpf(self::text($data['nome_fantasia'] ?? null, self::NAME)),
			'status' => self::text($data['descricao_situacao_cadastral'] ?? null, 40),
			'statusDate' => $date !== null && preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $date) === 1 ? $date : null,
			'activityCode' => is_int($code) && $code > 0 ? sprintf('%07d', $code) : null,
			'activity' => self::text($data['cnae_fiscal_descricao'] ?? null, self::LINE),
			'address' => [
				'line1' => self::join(', ', $street, $data['numero'] ?? null),
				'line2' => self::join(', ', $data['complemento'] ?? null, $data['bairro'] ?? null),
				'city' => self::text($data['municipio'] ?? null, 120),
				'region' => $region !== null && preg_match('/^[A-Z]{2}$/D', $region) === 1 && $region !== 'EX' ? $region : null,
				'postalCode' => preg_match('/^([0-9]{5})-?([0-9]{3})$/D', (string)self::text($data['cep'] ?? null, 9), $zip) === 1
					? $zip[1] . '-' . $zip[2] : null,
			],
		];
	}

	/** The name of an individual entrepreneur can end with the owner's CPF: it is left out. */
	private static function withoutCpf(?string $name): ?string {
		if ($name === null || preg_match('/^(.*\S)\s+([0-9]{3}\.?[0-9]{3}\.?[0-9]{3}-?[0-9]{2})$/Du', $name, $parts) !== 1) {
			return $name;
		}
		return TaxId::isCpf((string)preg_replace('/[^0-9]/', '', $parts[2])) ? $parts[1] : $name;
	}

	private static function join(string $separator, mixed ...$parts): ?string {
		$parts = array_filter(array_map(static fn (mixed $part): ?string => self::text($part, self::LINE), $parts),
			static fn (?string $part): bool => $part !== null);
		return $parts === [] ? null : mb_substr(implode($separator, $parts), 0, self::LINE);
	}

	/** Trimmed text without control characters, cut at the limit; null when empty or not a text. */
	private static function text(mixed $value, int $limit): ?string {
		if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
			return null;
		}
		$value = trim((string)preg_replace('/[\x00-\x1f\x7f\s]+/u', ' ', $value));
		return $value === '' ? null : mb_substr($value, 0, $limit);
	}
}
