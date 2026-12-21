<?php
/**
 * SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\LibreFinanceBrAccounting\Http;

/** Short-lived access tokens of the government APIs, shared by the instance's processes. */
interface TokenCache {
	public function get(string $key): ?string;

	public function set(string $key, #[\SensitiveParameter] string $token, int $ttlSeconds): void;

	public function remove(string $key): void;
}
