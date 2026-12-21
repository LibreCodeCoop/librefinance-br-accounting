<?php
/**
 * SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\LibreFinanceBrAccounting\Service;

use DomainException;

/** Rows refused by an import, by their 1-based position; nothing was saved. */
final class InvalidRowsException extends DomainException {
	/** @param list<array{row: int, error: string}> $rows */
	public function __construct(
		public readonly array $rows,
	) {
		parent::__construct('invalid_rows');
	}
}
