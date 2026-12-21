<?php
/**
 * SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\LibreFinanceBrAccounting\Domain\Cbs;

use DomainException;
use OCA\LibreFinanceBrAccounting\Domain\TaxId;

/**
 * Addresses of the asynchronous CBS assisted assessment API of the Receita
 * Federal (docs.receitafederal.gov.br/apuracao-cbs): one POST per kind of
 * data with the 8-character CNPJ base, then the request status and the
 * signed download link by ticket.
 */
final class CbsQuery {
	public const KINDS = ['debitos', 'creditos', 'pagamentos', 'recolhimentos'];
	public const DAILY_LIMIT = 4;
	public const TOKEN_URL = 'https://api.receitafederal.gov.br/token';
	private const BASE = [
		'production' => 'https://api.receitafederal.gov.br/apuracao-cbs/v2/',
		'restricted' => 'https://api.receitafederal.gov.br/prr-apuracao-cbs/v2/',
	];

	/** @throws DomainException invalid_cbs_kind */
	public static function kind(string $kind): string {
		if (!in_array($kind, self::KINDS, true)) {
			throw new DomainException('invalid_cbs_kind');
		}
		return $kind;
	}

	/** @throws DomainException invalid_environment */
	public static function base(string $environment): string {
		return self::BASE[$environment] ?? throw new DomainException('invalid_environment');
	}

	/** @throws DomainException invalid_cbs_kind, invalid_environment, invalid_tax_id */
	public static function requestUrl(string $environment, string $kind, string $cnpj): string {
		return self::base($environment) . self::kind($kind) . '/' . self::cnpjBase($cnpj);
	}

	/** @throws DomainException invalid_environment, invalid_ticket */
	public static function statusUrl(string $environment, string $ticket): string {
		return self::base($environment) . 'situacao/' . rawurlencode(self::ticket($ticket));
	}

	/** @throws DomainException invalid_environment, invalid_ticket */
	public static function downloadUrl(string $environment, string $ticket): string {
		return self::base($environment) . 'download/' . rawurlencode(self::ticket($ticket));
	}

	/**
	 * The CNPJ base (root, 8 characters) of the head office, alphanumeric
	 * CNPJ included.
	 *
	 * @throws DomainException invalid_tax_id
	 */
	public static function cnpjBase(string $cnpj): string {
		$normalized = TaxId::normalize($cnpj);
		if ($normalized === null || !TaxId::isCnpj($normalized)) {
			throw new DomainException('invalid_tax_id');
		}
		return substr($normalized, 0, 8);
	}

	/** @throws DomainException invalid_ticket */
	public static function ticket(string $ticket): string {
		if (preg_match('/^[A-Za-z0-9._-]{1,64}$/', $ticket) !== 1) {
			throw new DomainException('invalid_ticket');
		}
		return $ticket;
	}

	/**
	 * Map of the request status of the API to the stored status.
	 */
	public static function status(string $situacao): ?string {
		return match ($situacao) {
			'PENDENTE' => 'pending',
			'EM_PROCESSAMENTO' => 'processing',
			'CONCLUIDA' => 'completed',
			'ERRO' => 'error',
			'EXPIRADA' => 'expired',
			default => null,
		};
	}
}
