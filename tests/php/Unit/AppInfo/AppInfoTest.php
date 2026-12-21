<?php
/**
 * SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\LibreFinanceBrAccounting\Tests\Unit\AppInfo;

use PHPUnit\Framework\TestCase;

final class AppInfoTest extends TestCase {
	public function testTheAppIdAndNamespaceMatchTheCode(): void {
		$info = simplexml_load_file(__DIR__ . '/../../../../appinfo/info.xml');
		self::assertNotFalse($info);
		self::assertSame('librefinance_br_accounting', (string)$info->id);
		self::assertSame('LibreFinanceBrAccounting', (string)$info->namespace);
		$source = (string)file_get_contents(__DIR__ . '/../../../../lib/AppInfo/Application.php');
		self::assertStringContainsString("APP_ID = 'librefinance_br_accounting'", $source);
	}

	public function testTablesUseTheAppPrefix(): void {
		foreach (glob(__DIR__ . '/../../../../lib/Migration/*.php') ?: [] as $file) {
			preg_match_all("/createTable\\('([a-z_]+)'\\)/", (string)file_get_contents($file), $tables);
			foreach ($tables[1] as $table) {
				self::assertStringStartsWith('lfba_', $table);
			}
		}
	}
}
