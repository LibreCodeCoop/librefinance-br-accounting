<?php
/**
 * SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\LibreFinanceBrAccounting\Http;

final class HttpResponse {
	public function __construct(
		public readonly int $status,
		public readonly string $body,
	) {
	}

	/** @return array<string, mixed> the JSON object of the body, or [] */
	public function json(): array {
		try {
			$value = json_decode($this->body, true, 64, JSON_THROW_ON_ERROR);
		} catch (\JsonException) {
			return [];
		}
		return is_array($value) ? $value : [];
	}
}
