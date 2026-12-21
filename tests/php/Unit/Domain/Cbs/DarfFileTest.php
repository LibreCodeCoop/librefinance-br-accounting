<?php
/**
 * SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\LibreFinanceBrAccounting\Tests\Unit\Domain\Cbs;

use DomainException;
use OCA\LibreFinanceBrAccounting\Domain\Cbs\DarfFile;
use PHPUnit\Framework\TestCase;

final class DarfFileTest extends TestCase {
	private const BARCODE = '85890000001500752381202708311122233300018100000001';

	private static function generated(array $darf = [], array $payment = []): string {
		return (string)json_encode(['tiqueteSolicitacao' => 'D-1', 'cdRetorno' => 'DARF_GERADO',
			'darf' => $darf + ['chavePIX' => '00020126SYNTHETIC', 'codigoBarras' => substr(self::BARCODE, 0, 48),
				'linkDarfPDF' => 'https://signed.example/darf.pdf'],
			'informacoesPagamento' => $payment + ['dataMaximaPagamento' => '2027-09-25', 'valorDarfPrincipal' => 1500,
				'valorDarfMulta' => 0.5, 'valorDarfJuros' => 0.25, 'valorDarfTotal' => 1500.75]]);
	}

	public function testGeneratedDarf(): void {
		self::assertSame([
			'generated' => true, 'code' => 'DARF_GERADO', 'message' => null, 'pixCode' => '00020126SYNTHETIC',
			'barcode' => substr(self::BARCODE, 0, 48), 'pdfUrl' => 'https://signed.example/darf.pdf', 'dueDate' => '2027-09-25',
			'principal' => 150000, 'fine' => 50, 'interest' => 25, 'total' => 150075,
		], DarfFile::parse(self::generated()));
	}

	public function testRefusedInputKeepsTheCodeAndMessage(): void {
		$file = DarfFile::parse('{"cdRetorno":"DADOS_DE_ENTRADA_INVALIDOS","mensagem":"Sem saldo","dadosInvalidos":[]}');
		self::assertFalse($file['generated']);
		self::assertSame(['DADOS_DE_ENTRADA_INVALIDOS', 'Sem saldo', null], [$file['code'], $file['message'], $file['total']]);
	}

	public function testMalformedBarcodeRefused(): void {
		$this->expectExceptionObject(new DomainException('invalid_darf_file'));
		DarfFile::parse(self::generated(['codigoBarras' => '123']));
	}

	public function testPdfLinkMustBeHttps(): void {
		$this->expectExceptionObject(new DomainException('invalid_darf_file'));
		DarfFile::parse(self::generated(['linkDarfPDF' => 'http://signed.example/darf.pdf']));
	}

	public function testImpossibleDeadlineRefused(): void {
		$this->expectExceptionObject(new DomainException('invalid_darf_file'));
		DarfFile::parse(self::generated([], ['dataMaximaPagamento' => '2027-02-30']));
	}

	public function testNotJsonRefused(): void {
		$this->expectExceptionObject(new DomainException('invalid_darf_file'));
		DarfFile::parse('<html>');
	}
}
