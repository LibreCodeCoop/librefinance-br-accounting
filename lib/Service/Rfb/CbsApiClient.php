<?php
/**
 * SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\LibreFinanceBrAccounting\Service\Rfb;

use DomainException;
use OCA\LibreFinanceBrAccounting\Domain\Cbs\CbsQuery;
use OCA\LibreFinanceBrAccounting\Domain\Cbs\CbsResultFile;
use OCA\LibreFinanceBrAccounting\Http\HttpResponse;
use OCA\LibreFinanceBrAccounting\Http\HttpTransport;
use OCA\LibreFinanceBrAccounting\Http\TokenCache;
use OCA\LibreFinanceBrAccounting\Http\TransportException;

/**
 * Client of the CBS assisted assessment API with a Receita Integra
 * credential (OAuth2 client credentials). The access token lasts one hour
 * and the Receita allows two tokens per hour, so it is cached and reused
 * until shortly before it expires. Errors become domain codes; no secret,
 * token or signed link is ever part of an error or a return value other
 * than the downloaded file.
 */
final class CbsApiClient {
	private const TOKEN_MARGIN = 120;

	public function __construct(
		private HttpTransport $http,
		private TokenCache $cache,
	) {
	}

	/**
	 * @param array{clientId: string, secret: string} $credential
	 * @return array{ticket: string, etaSeconds: ?int}
	 * @throws DomainException rfb_* codes
	 */
	public function request(string $environment, #[\SensitiveParameter] array $credential, string $kind, string $cnpj): array {
		return $this->submit($environment, $credential, CbsQuery::requestUrl($environment, $kind, $cnpj), ['urlRetorno' => '']);
	}

	/**
	 * Ask for the DARF of the company's own CBS of a period (PCONT): the
	 * whole balance, or $partialCents of it. Asynchronous like the queries;
	 * not counted in the daily limit.
	 *
	 * @param array{clientId: string, secret: string} $credential
	 * @return array{ticket: string, etaSeconds: ?int}
	 * @throws DomainException invalid_month, invalid_amount, rfb_* codes
	 */
	public function requestDarf(string $environment, #[\SensitiveParameter] array $credential, string $cnpj, string $period,
		?int $partialCents): array {
		if (preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $period, $m) !== 1) {
			throw new DomainException('invalid_month');
		}
		if ($partialCents !== null && $partialCents <= 0) {
			throw new DomainException('invalid_amount');
		}
		$body = ['urlRetorno' => '', 'pa' => $m[2] . '/' . $m[1],
			'opcaoPagamento' => $partialCents === null ? 'PAGAMENTO_TOTAL' : 'PAGAMENTO_PARCIAL'];
		if ($partialCents !== null) {
			$body['valorDarfParcial'] = round($partialCents / 100, 2);
		}
		return $this->submit($environment, $credential, CbsQuery::base($environment) . 'pcont/' . CbsQuery::cnpjBase($cnpj), $body);
	}

	/**
	 * @param array{clientId: string, secret: string} $credential
	 * @param array<string, mixed> $body
	 * @return array{ticket: string, etaSeconds: ?int}
	 */
	private function submit(string $environment, #[\SensitiveParameter] array $credential, string $url, array $body): array {
		$json = json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
		$response = $this->call($environment, $credential, fn (array $headers): HttpResponse
			=> $this->http->post($url, $headers + ['Content-Type' => 'application/json'], $json));
		if ($response->status !== 201 && $response->status !== 200) {
			throw new DomainException(self::error($response->status));
		}
		$body = $response->json();
		$ticket = $body['tiqueteSolicitacao'] ?? null;
		if (!is_string($ticket)) {
			throw new DomainException('rfb_invalid_response');
		}
		$eta = $body['tEASegundos'] ?? null;
		return ['ticket' => CbsQuery::ticket($ticket), 'etaSeconds' => is_int($eta) && $eta >= 0 ? $eta : null];
	}

	/**
	 * @param array{clientId: string, secret: string} $credential
	 * @return array{status: string, errorCode: ?string}
	 * @throws DomainException rfb_* codes
	 */
	public function status(string $environment, #[\SensitiveParameter] array $credential, string $ticket): array {
		$url = CbsQuery::statusUrl($environment, $ticket);
		$response = $this->call($environment, $credential, fn (array $headers): HttpResponse
			=> $this->http->get($url, $headers + ['Accept' => 'application/json']));
		if ($response->status !== 200) {
			throw new DomainException(self::error($response->status));
		}
		$body = $response->json();
		$status = CbsQuery::status(is_string($body['situacao'] ?? null) ? $body['situacao'] : '');
		if ($status === null) {
			throw new DomainException('rfb_invalid_response');
		}
		$code = $body['codigoErro'] ?? null;
		return ['status' => $status, 'errorCode' => is_string($code) ? substr($code, 0, 64) : null];
	}

	/**
	 * The result file of a completed request: the download link of the API,
	 * then a plain GET of the signed link (no token).
	 *
	 * @param array{clientId: string, secret: string} $credential
	 * @throws DomainException rfb_* codes
	 */
	public function download(string $environment, #[\SensitiveParameter] array $credential, string $ticket): string {
		$url = CbsQuery::downloadUrl($environment, $ticket);
		$response = $this->call($environment, $credential, fn (array $headers): HttpResponse
			=> $this->http->get($url, $headers + ['Accept' => 'application/json']));
		if ($response->status === 404) {
			throw new DomainException('rfb_file_unavailable');
		}
		if ($response->status !== 200) {
			throw new DomainException(self::error($response->status));
		}
		$signed = $response->json()['urlAssinada'] ?? null;
		if (!is_string($signed) || !str_starts_with($signed, 'https://')) {
			throw new DomainException('rfb_invalid_response');
		}
		try {
			$file = $this->http->get($signed, []);
		} catch (TransportException) {
			throw new DomainException('rfb_unavailable');
		}
		if ($file->status !== 200) {
			throw new DomainException($file->status === 404 || $file->status === 403 ? 'rfb_file_unavailable' : self::error($file->status));
		}
		if (strlen($file->body) > CbsResultFile::MAX_BYTES) {
			throw new DomainException('invalid_cbs_file');
		}
		return $file->body;
	}

	/**
	 * @param array{clientId: string, secret: string} $credential
	 * @param callable(array<string, string>): HttpResponse $send
	 */
	private function call(string $environment, #[\SensitiveParameter] array $credential, callable $send): HttpResponse {
		$token = $this->token($environment, $credential);
		try {
			$response = $send(['Authorization' => 'Bearer ' . $token]);
		} catch (TransportException) {
			throw new DomainException('rfb_unavailable');
		}
		if ($response->status === 401) {
			// A revoked or early-expired token: drop it; the next call asks for a new one.
			$this->cache->remove(self::tokenKey($environment, $credential));
		}
		return $response;
	}

	/** @param array{clientId: string, secret: string} $credential */
	private function token(string $environment, #[\SensitiveParameter] array $credential): string {
		CbsQuery::base($environment);
		$key = self::tokenKey($environment, $credential);
		$cached = $this->cache->get($key);
		if ($cached !== null) {
			return $cached;
		}
		try {
			$response = $this->http->post(CbsQuery::TOKEN_URL, [
				'Authorization' => 'Basic ' . base64_encode($credential['clientId'] . ':' . $credential['secret']),
				'Content-Type' => 'application/x-www-form-urlencoded',
				'Accept' => 'application/json',
			], 'grant_type=client_credentials');
		} catch (TransportException) {
			throw new DomainException('rfb_unavailable');
		}
		if ($response->status !== 200) {
			throw new DomainException(match ($response->status) {
				400, 401, 403 => 'rfb_credential_rejected',
				default => self::error($response->status),
			});
		}
		$body = $response->json();
		$token = $body['access_token'] ?? null;
		if (!is_string($token) || $token === '') {
			throw new DomainException('rfb_invalid_response');
		}
		$ttl = is_int($body['expires_in'] ?? null) ? $body['expires_in'] : 3600;
		$this->cache->set($key, $token, max(60, min(3600, $ttl) - self::TOKEN_MARGIN));
		return $token;
	}

	/** @param array{clientId: string, secret: string} $credential */
	private static function tokenKey(string $environment, #[\SensitiveParameter] array $credential): string {
		// The secret is part of the key so that a new secret never reuses a token of the old one.
		return 'token/' . hash('sha256', $environment . "\x1f" . $credential['clientId'] . "\x1f" . $credential['secret']);
	}

	public static function error(int $status): string {
		return match (true) {
			$status === 400 => 'rfb_invalid_request',
			$status === 401, $status === 403 => 'rfb_unauthorized',
			$status === 404 => 'rfb_not_found',
			$status === 429 => 'rfb_rate_limited',
			default => 'rfb_unavailable',
		};
	}
}
