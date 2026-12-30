<?php
/**
 * SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\LibreFinanceBrAccounting\Tests\Unit\Service;

use OCA\LibreFinanceBrAccounting\Service\CnpjLookupService;
use PHPUnit\Framework\TestCase;

final class CnpjLookupServiceTest extends TestCase {
	public function testOnlyAPlainHttpsAddressTurnsTheLookupOn(): void {
		self::assertSame('https://cnpj.example.test/', CnpjLookupService::validUrl('https://cnpj.example.test'));
		self::assertSame('https://cnpj.example.test:8443/api/v1/', CnpjLookupService::validUrl(' https://cnpj.example.test:8443/api/v1/ '));
		foreach (['', 'cnpj.example.test', 'http://cnpj.example.test', 'https://', 'https://user:pass@cnpj.example.test',
			'https://cnpj.example.test/?key=', 'https://cnpj.example.test/#x', 'file:///etc/passwd'] as $url) {
			self::assertNull(CnpjLookupService::validUrl($url), $url);
		}
	}
}
