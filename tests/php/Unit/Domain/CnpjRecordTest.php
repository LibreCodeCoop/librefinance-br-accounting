<?php
/**
 * SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\LibreFinanceBrAccounting\Tests\Unit\Domain;

use DomainException;
use OCA\LibreFinanceBrAccounting\Domain\CnpjRecord;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Synthetic answers only, in the format of the service. */
final class CnpjRecordTest extends TestCase {
	private const CNPJ = '11222333000181';

	/** @param array<string, mixed> $change */
	private static function answer(array $change = []): string {
		return (string)json_encode([...[
			'cnpj' => self::CNPJ, 'razao_social' => ' COMERCIO  SINTETICO LTDA ', 'nome_fantasia' => 'LOJA SINTETICA',
			'descricao_situacao_cadastral' => 'ATIVA', 'data_situacao_cadastral' => '2020-02-03',
			'cnae_fiscal' => 111301, 'cnae_fiscal_descricao' => 'Cultivo de arroz', 'descricao_tipo_de_logradouro' => 'RUA',
			'logradouro' => 'DAS FLORES', 'numero' => '10', 'complemento' => 'SALA 2', 'bairro' => 'CENTRO',
			'cep' => '20000100', 'uf' => 'RJ', 'municipio' => 'RIO DE JANEIRO',
			'ddd_telefone_1' => '2199999999', 'email' => 'owner@example.test',
			'qsa' => [['nome_socio' => 'PESSOA SINTETICA', 'cnpj_cpf_do_socio' => '***222333**']],
		], ...$change]);
	}

	public function testKeepsOnlyTheCompanyData(): void {
		$record = CnpjRecord::fromAnswer(self::answer(), self::CNPJ);
		self::assertSame([
			'cnpj' => self::CNPJ, 'legalName' => 'COMERCIO SINTETICO LTDA', 'tradeName' => 'LOJA SINTETICA',
			'status' => 'ATIVA', 'statusDate' => '2020-02-03', 'activityCode' => '0111301', 'activity' => 'Cultivo de arroz',
			'address' => ['line1' => 'RUA DAS FLORES, 10', 'line2' => 'SALA 2, CENTRO', 'city' => 'RIO DE JANEIRO',
				'region' => 'RJ', 'postalCode' => '20000-100'],
		], $record);
		foreach (['PESSOA', '222333**', '99999999', 'owner@'] as $personal) {
			self::assertStringNotContainsString($personal, (string)json_encode($record));
		}
	}

	public function testTheCpfOfAnIndividualEntrepreneurIsLeftOutOfTheName(): void {
		$name = static fn (string $value): string => CnpjRecord::fromAnswer(self::answer(['razao_social' => $value]), self::CNPJ)['legalName'];
		self::assertSame('PESSOA SINTETICA', $name('PESSOA SINTETICA 52998224725'));
		self::assertSame('PESSOA SINTETICA', $name('PESSOA SINTETICA 529.982.247-25'));
		self::assertSame('12.345.678 PESSOA SINTETICA', $name('12.345.678 PESSOA SINTETICA'));
		self::assertSame('LOTE 12345678901', $name('LOTE 12345678901'));
	}

	public function testMissingFieldsAreNull(): void {
		$record = CnpjRecord::fromAnswer((string)json_encode(['cnpj' => '11.222.333/0001-81', 'razao_social' => 'X',
			'uf' => 'EX', 'cep' => '1', 'numero' => 10, 'data_situacao_cadastral' => 'ontem']), self::CNPJ);
		self::assertSame([null, null, null, null, null], array_values($record['address']));
		self::assertSame([null, null, null, null], [$record['tradeName'], $record['status'], $record['statusDate'], $record['activityCode']]);
	}

	/** @return array<string, array{string}> */
	public static function invalid(): array {
		return [
			'not JSON' => ['<html>'],
			'another CNPJ' => [self::answer(['cnpj' => '11444777000161'])],
			'no name' => [self::answer(['razao_social' => ' '])],
		];
	}

	#[DataProvider('invalid')]
	public function testUnreadableAnswersAreRefused(string $body): void {
		$this->expectExceptionObject(new DomainException('cnpj_lookup_invalid'));
		CnpjRecord::fromAnswer($body, self::CNPJ);
	}
}
