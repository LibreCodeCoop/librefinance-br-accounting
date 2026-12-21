<?php
/**
 * SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\LibreFinanceBrAccounting\Tests\Unit\Domain\Cbs;

use DomainException;
use OCA\LibreFinanceBrAccounting\Domain\Cbs\CbsQuery;
use OCA\LibreFinanceBrAccounting\Domain\Cbs\CbsResultFile;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CbsResultFileTest extends TestCase {
	public function testDebitsAreReadPerDocumentWithAssessedAndOutstandingCents(): void {
		$file = CbsResultFile::parse('debitos', json_encode([
			'tiqueteSolicitacao' => 't1', 'ni' => '12345678', 'niConsumidor' => '12345678000195',
			'geradoEm' => '2027-02-03T10:00:00-03:00',
			'apuracao' => [
				['pa' => '01/2027', 'debitos' => [
					['origem' => 1, 'documento' => 2, 'chave' => 'NFS-A', 'emissao' => '2027-01-10T09:00:00-03:00',
						'cbs' => ['apurado' => 88.5, 'saldoDevedor' => 88.5]],
					['origem' => 1, 'documento' => 2, 'chave' => 'NFS-B', 'emissao' => '2027-01-11T09:00:00-03:00',
						'cbs' => ['apurado' => 12, 'extinto' => 2.01, 'saldoDevedor' => '9.99']],
				]],
			],
		]));
		self::assertSame('12345678', $file['ni']);
		self::assertCount(2, $file['items']);
		self::assertSame('2027-01', $file['items'][0]['period']);
		self::assertSame(8850, $file['items'][0]['amount']);
		self::assertSame(8850, $file['items'][0]['balance']);
		self::assertSame('NFS-A', $file['items'][0]['documentKey']);
		self::assertSame(1200, $file['items'][1]['amount']);
		self::assertSame(999, $file['items'][1]['balance']);
		self::assertNotSame($file['items'][0]['key'], $file['items'][1]['key']);
	}

	public function testCreditBalanceIsTheUnusedCreditBalance(): void {
		$file = CbsResultFile::parse('creditos', json_encode(['apuracao' => [
			['pa' => '12/2027', 'creditos' => [
				['origem' => 3, 'documento' => 1, 'chave' => 'NFE-1', 'cbs' => ['apurado' => 50,
					'apropriacao' => ['apropriado' => 50, 'utilizacao' => ['utilizado' => 20,
						'naoUtilizado' => ['saldoCredor' => 30]]]]],
				['origem' => 3, 'documento' => 1, 'chave' => 'NFE-2', 'cbs' => ['apurado' => 7]],
			]],
		]]));
		self::assertSame([5000, 3000], [$file['items'][0]['amount'], $file['items'][0]['balance']]);
		self::assertSame([700, 0], [$file['items'][1]['amount'], $file['items'][1]['balance']]);
		self::assertSame('2027-12', $file['items'][0]['period']);
	}

	public function testPaymentsAreReadPerCompositionLine(): void {
		$file = CbsResultFile::parse('pagamentos', json_encode(['apuracao' => [
			['dataArrecadacao' => '2027-02-27', 'pagamentos' => [
				['numeroDARF' => '07202700000000001', 'tipo' => 2, 'composicao' => [
					['sequencial' => 1, 'pa' => '01/2027', 'vencimento' => '2027-02-26', 'principal' => 100, 'multa' => 0.33, 'juros' => 0, 'total' => 100.33],
					['sequencial' => 2, 'pa' => '12/2026', 'vencimento' => '2027-01-29', 'principal' => 10, 'multa' => 0, 'juros' => 0, 'total' => 10],
				]],
			]],
		]]));
		self::assertCount(2, $file['items']);
		self::assertSame('2027-01', $file['items'][0]['period']);
		self::assertSame([10000, 10033], [$file['items'][0]['amount'], $file['items'][0]['balance']]);
		self::assertSame('2027-02-27', $file['items'][0]['date']);
		self::assertSame(2, $file['items'][0]['origin']);
		self::assertSame('07202700000000001', $file['items'][0]['data']['numeroDARF']);
	}

	public function testTheSameDocumentTwiceInOneFileKeepsTheLastLine(): void {
		$line = static fn (float $value): array => ['origem' => 1, 'documento' => 2, 'chave' => 'K', 'cbs' => ['apurado' => $value, 'saldoDevedor' => $value]];
		$file = CbsResultFile::parse('debitos', json_encode(['apuracao' => [
			['pa' => '03/2027', 'debitos' => [$line(1.0), $line(2.5)]],
		]]));
		self::assertCount(1, $file['items']);
		self::assertSame(250, $file['items'][0]['amount']);
	}

	public function testAnEmptyAssessmentIsValid(): void {
		self::assertSame([], CbsResultFile::parse('recolhimentos', '{"apuracao":[]}')['items']);
	}

	/** @return array<string, array{string, string}> */
	public static function invalidFiles(): array {
		return [
			'not json' => ['debitos', '{'],
			'no assessment' => ['debitos', '{}'],
			'bad period' => ['debitos', '{"apuracao":[{"pa":"2027-01","debitos":[]}]}'],
			'debit without cbs' => ['debitos', '{"apuracao":[{"pa":"01/2027","debitos":[{"chave":"x"}]}]}'],
			'bad amount' => ['debitos', '{"apuracao":[{"pa":"01/2027","debitos":[{"cbs":{"apurado":"1,00"}}]}]}'],
			'payment without date' => ['pagamentos', '{"apuracao":[{"pagamentos":[]}]}'],
			'payment without DARF' => ['pagamentos', '{"apuracao":[{"dataArrecadacao":"2027-01-01","pagamentos":[{"composicao":[]}]}]}'],
		];
	}

	#[DataProvider('invalidFiles')]
	public function testInvalidFilesAreRefused(string $kind, string $json): void {
		$this->expectException(DomainException::class);
		$this->expectExceptionMessage('invalid_cbs_file');
		CbsResultFile::parse($kind, $json);
	}

	public function testCents(): void {
		self::assertSame(0, CbsResultFile::cents(0));
		self::assertSame(123456, CbsResultFile::cents(1234.56));
		self::assertSame(10, CbsResultFile::cents('0.1'));
		self::assertSame(-505, CbsResultFile::cents('-5.05'));
		self::assertSame(1999999999999, CbsResultFile::cents(19999999999.99));
	}

	public function testQueryAddresses(): void {
		self::assertSame('https://api.receitafederal.gov.br/prr-apuracao-cbs/v2/debitos/11222333',
			CbsQuery::requestUrl('restricted', 'debitos', '11.222.333/0001-81'));
		self::assertSame('https://api.receitafederal.gov.br/apuracao-cbs/v2/recolhimentos/12ABC345',
			CbsQuery::requestUrl('production', 'recolhimentos', '12ABC34501DE35'));
		self::assertSame('https://api.receitafederal.gov.br/apuracao-cbs/v2/situacao/abc-1',
			CbsQuery::statusUrl('production', 'abc-1'));
		self::assertSame('https://api.receitafederal.gov.br/prr-apuracao-cbs/v2/download/abc-1',
			CbsQuery::downloadUrl('restricted', 'abc-1'));
		self::assertSame('completed', CbsQuery::status('CONCLUIDA'));
		self::assertNull(CbsQuery::status('OUTRA'));
	}

	/** @return array<string, array{callable(): mixed, string}> */
	public static function invalidQueries(): array {
		return [
			'kind' => [static fn () => CbsQuery::kind('darf'), 'invalid_cbs_kind'],
			'environment' => [static fn () => CbsQuery::base('sandbox'), 'invalid_environment'],
			'cnpj' => [static fn () => CbsQuery::cnpjBase('11222333000100'), 'invalid_tax_id'],
			'cpf' => [static fn () => CbsQuery::cnpjBase('52998224725'), 'invalid_tax_id'],
			'ticket' => [static fn () => CbsQuery::ticket('../x'), 'invalid_ticket'],
		];
	}

	#[DataProvider('invalidQueries')]
	public function testInvalidQueries(callable $call, string $error): void {
		$this->expectExceptionMessage($error);
		$call();
	}
}
