<?php
/**
 * SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\LibreFinanceBrAccounting\Http;

/**
 * The few HTTP calls the government clients make. One small seam so that the
 * clients are tested without the network and without Nextcloud.
 */
interface HttpTransport {
	/** Seconds to wait for an answer. */
	public const TIMEOUT = 30;

	/**
	 * @param array<string, string> $headers
	 * @throws TransportException when no HTTP answer was received
	 */
	public function post(string $url, array $headers, string $body): HttpResponse;

	/**
	 * @param array<string, string> $headers
	 * @throws TransportException when no HTTP answer was received
	 */
	public function get(string $url, array $headers, int $timeout = self::TIMEOUT): HttpResponse;
}
