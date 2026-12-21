<?php
/**
 * SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\LibreFinanceBrAccounting\Http;

use OCP\ICache;
use OCP\ICacheFactory;

/**
 * TokenCache over the distributed memory cache of the instance. Without a
 * configured memory cache Nextcloud gives a null cache: every call then asks
 * for a new token, which the Receita limits to two per hour.
 */
final class NextcloudTokenCache implements TokenCache {
	private ICache $cache;

	public function __construct(ICacheFactory $caches) {
		$this->cache = $caches->createDistributed('librefinance_br_accounting_tokens');
	}

	public function get(string $key): ?string {
		$value = $this->cache->get($key);
		return is_string($value) && $value !== '' ? $value : null;
	}

	public function set(string $key, #[\SensitiveParameter] string $token, int $ttlSeconds): void {
		$this->cache->set($key, $token, $ttlSeconds);
	}

	public function remove(string $key): void {
		$this->cache->remove($key);
	}
}
