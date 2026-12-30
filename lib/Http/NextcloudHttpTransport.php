<?php
/**
 * SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\LibreFinanceBrAccounting\Http;

use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;

/** HttpTransport over the Nextcloud HTTP client (proxy and CA settings of the instance). */
final class NextcloudHttpTransport implements HttpTransport {
	public function __construct(
		private IClientService $clients,
	) {
	}

	public function post(string $url, array $headers, string $body): HttpResponse {
		return $this->send(fn () => $this->clients->newClient()->post($url, $this->options($headers) + ['body' => $body]));
	}

	public function get(string $url, array $headers, int $timeout = self::TIMEOUT): HttpResponse {
		return $this->send(fn () => $this->clients->newClient()->get($url, $this->options($headers, $timeout)));
	}

	/**
	 * @param array<string, string> $headers
	 * @return array<string, mixed>
	 */
	private function options(array $headers, int $timeout = self::TIMEOUT): array {
		return ['headers' => $headers, 'timeout' => $timeout, 'http_errors' => false, 'nextcloud' => ['allow_local_address' => false]];
	}

	/** @param callable(): IResponse $call */
	private function send(callable $call): HttpResponse {
		try {
			$response = $call();
		} catch (\Throwable $e) {
			// The message of a client error can carry the URL; keep only the class.
			throw new TransportException('transport_failed: ' . $e::class);
		}
		$body = $response->getBody();
		return new HttpResponse($response->getStatusCode(), is_string($body) ? $body : (string)stream_get_contents($body));
	}
}
