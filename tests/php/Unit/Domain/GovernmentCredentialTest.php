<?php
/**
 * SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\LibreFinanceBrAccounting\Tests\Unit\Domain;

use DomainException;
use OCA\LibreFinanceBrAccounting\Domain\GovernmentCredential;
use OCA\LibreFinanceBrAccounting\Domain\ReferentialCode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class GovernmentCredentialTest extends TestCase {
	public function testKindsAndEnvironments(): void {
		self::assertSame('rfb_integra', GovernmentCredential::kind('rfb_integra'));
		self::assertSame('cgibs', GovernmentCredential::kind('cgibs'));
		self::assertSame('production', GovernmentCredential::environment('production'));
		$this->expectExceptionObject(new DomainException('invalid_credential_kind'));
		GovernmentCredential::kind('serpro');
	}

	public function testClientIdIsTrimmedPrintableAscii(): void {
		self::assertSame('abc-123_XYZ', GovernmentCredential::clientId("  abc-123_XYZ\n"));
		foreach (['', 'with space', str_repeat('a', 129), "tab\tid", 'acentuação'] as $value) {
			try {
				GovernmentCredential::clientId($value);
				self::fail('accepted ' . $value);
			} catch (DomainException $e) {
				self::assertSame('invalid_client_id', $e->getMessage());
			}
		}
	}

	public function testSecretIsNeverTrimmedAndMustBePrintable(): void {
		self::assertSame('s3cr3t/+=', GovernmentCredential::clientSecret('s3cr3t/+='));
		$this->expectExceptionObject(new DomainException('invalid_client_secret'));
		GovernmentCredential::clientSecret(' s3cr3t');
	}

	/** @return array<string, array{?string, bool, string, ?string, bool}> */
	public static function secretCases(): array {
		return [
			'first save without secret' => [null, false, 'id-1', null, true],
			'first save with secret' => [null, false, 'id-1', 'x', false],
			'same client id keeps the secret' => ['id-1', true, 'id-1', null, false],
			'new client id needs its secret' => ['id-1', true, 'id-2', null, true],
			'new client id with its secret' => ['id-1', true, 'id-2', 'y', false],
			'row without stored secret' => ['id-1', false, 'id-1', null, true],
		];
	}

	#[DataProvider('secretCases')]
	public function testSecretRequired(?string $stored, bool $secretStored, string $clientId, ?string $secret,
		bool $required): void {
		self::assertSame($required, GovernmentCredential::secretRequired($stored, $secretStored, $clientId, $secret));
	}

	public function testReferentialCodeFormat(): void {
		foreach (['1', '1.01', '1.01.01.01.01', '3.11.01.01.01.08'] as $code) {
			self::assertTrue(ReferentialCode::isValid($code), $code);
		}
		foreach (['', '0.01', '1.1', '1.01.', '1.01.01.01.01.01.01.01', 'A.01', "1.01\n"] as $code) {
			self::assertFalse(ReferentialCode::isValid($code), $code);
		}
	}
}
