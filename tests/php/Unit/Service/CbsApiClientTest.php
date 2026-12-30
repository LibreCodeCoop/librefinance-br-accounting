<?php
/**
 * SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\LibreFinanceBrAccounting\Tests\Unit\Service;

use DomainException;
use OCA\LibreFinanceBrAccounting\Http\HttpResponse;
use OCA\LibreFinanceBrAccounting\Http\HttpTransport;
use OCA\LibreFinanceBrAccounting\Http\TokenCache;
use OCA\LibreFinanceBrAccounting\Http\TransportException;
use OCA\LibreFinanceBrAccounting\Service\Rfb\CbsApiClient;
use PHPUnit\Framework\TestCase;

final class CbsApiClientTest extends TestCase {
	private const CREDENTIAL = ['clientId' => 'client-1', 'secret' => 'secret-1'];

	private FakeTransport $http;
	private ArrayTokenCache $cache;
	private CbsApiClient $client;

	protected function setUp(): void {
		$this->http = new FakeTransport();
		$this->cache = new ArrayTokenCache();
		$this->client = new CbsApiClient($this->http, $this->cache);
	}

	public function testRequestGetsATokenOnceAndSendsTheCnpjBase(): void {
		$this->http->queue(200, '{"access_token":"tok-1","expires_in":3600}');
		$this->http->queue(201, '{"tiqueteSolicitacao":"T-1","tEASegundos":120}');
		$this->http->queue(201, '{"tiqueteSolicitacao":"T-2","tEASegundos":-1}');

		self::assertSame(['ticket' => 'T-1', 'etaSeconds' => 120],
			$this->client->request('restricted', self::CREDENTIAL, 'debitos', '11222333000181'));
		self::assertSame(['ticket' => 'T-2', 'etaSeconds' => null],
			$this->client->request('restricted', self::CREDENTIAL, 'creditos', '11222333000181'));

		[$token, $first, $second] = $this->http->calls;
		self::assertSame(['POST', 'https://api.receitafederal.gov.br/token'], [$token['method'], $token['url']]);
		self::assertSame('Basic ' . base64_encode('client-1:secret-1'), $token['headers']['Authorization']);
		self::assertSame('grant_type=client_credentials', $token['body']);
		self::assertSame('https://api.receitafederal.gov.br/prr-apuracao-cbs/v2/debitos/11222333', $first['url']);
		self::assertSame('Bearer tok-1', $first['headers']['Authorization']);
		self::assertSame('{"urlRetorno":""}', $first['body']);
		self::assertSame('https://api.receitafederal.gov.br/prr-apuracao-cbs/v2/creditos/11222333', $second['url']);
		self::assertSame(3480, $this->cache->ttl[array_key_first($this->cache->ttl)]);
	}

	public function testDarfRequestSendsThePeriodAndTheOption(): void {
		$this->http->queue(200, '{"access_token":"tok-1","expires_in":3600}');
		$this->http->queue(201, '{"tiqueteSolicitacao":"D-1","tEASegundos":30}');
		$this->http->queue(201, '{"tiqueteSolicitacao":"D-2"}');
		self::assertSame(['ticket' => 'D-1', 'etaSeconds' => 30],
			$this->client->requestDarf('production', self::CREDENTIAL, '11222333000181', '2027-08', null));
		$this->client->requestDarf('production', self::CREDENTIAL, '11222333000181', '2027-08', 150075);
		[, $total, $partial] = $this->http->calls;
		self::assertSame('https://api.receitafederal.gov.br/apuracao-cbs/v2/pcont/11222333', $total['url']);
		self::assertSame('{"urlRetorno":"","pa":"08/2027","opcaoPagamento":"PAGAMENTO_TOTAL"}', $total['body']);
		self::assertSame('https://api.receitafederal.gov.br/apuracao-cbs/v2/pcont/11222333', $partial['url']);
		self::assertSame('{"urlRetorno":"","pa":"08/2027","opcaoPagamento":"PAGAMENTO_PARCIAL","valorDarfParcial":1500.75}', $partial['body']);
	}

	public function testDarfRequestRefusesAZeroPartialAmount(): void {
		$this->expectExceptionMessage('invalid_amount');
		$this->client->requestDarf('restricted', self::CREDENTIAL, '11222333000181', '2027-08', 0);
	}

	public function testAnotherSecretDoesNotReuseTheToken(): void {
		$this->http->queue(200, '{"access_token":"tok-1","expires_in":3600}');
		$this->http->queue(201, '{"tiqueteSolicitacao":"T-1"}');
		$this->http->queue(200, '{"access_token":"tok-2","expires_in":3600}');
		$this->http->queue(201, '{"tiqueteSolicitacao":"T-2"}');
		$this->client->request('restricted', self::CREDENTIAL, 'debitos', '11222333000181');
		$this->client->request('restricted', ['clientId' => 'client-1', 'secret' => 'new'], 'debitos', '11222333000181');
		self::assertSame('Bearer tok-2', $this->http->calls[3]['headers']['Authorization']);
	}

	public function testRejectedCredential(): void {
		$this->http->queue(401, '{"error":"invalid_client"}');
		$this->expectExceptionMessage('rfb_credential_rejected');
		$this->client->request('restricted', self::CREDENTIAL, 'debitos', '11222333000181');
	}

	public function testUnauthorizedApiCallDropsTheCachedToken(): void {
		$this->http->queue(200, '{"access_token":"tok-1"}');
		$this->http->queue(401, '{"codigoErro":"NAO_AUTORIZADO"}');
		try {
			$this->client->request('production', self::CREDENTIAL, 'pagamentos', '11222333000181');
			self::fail('expected an error');
		} catch (DomainException $e) {
			self::assertSame('rfb_unauthorized', $e->getMessage());
		}
		self::assertSame([], $this->cache->values);
	}

	public function testLimitAndOutage(): void {
		$this->http->queue(200, '{"access_token":"tok-1"}');
		$this->http->queue(429, '');
		try {
			$this->client->request('restricted', self::CREDENTIAL, 'debitos', '11222333000181');
			self::fail('expected an error');
		} catch (DomainException $e) {
			self::assertSame('rfb_rate_limited', $e->getMessage());
		}
		$this->http->fail = true;
		$this->expectExceptionMessage('rfb_unavailable');
		$this->client->status('restricted', self::CREDENTIAL, 'T-1');
	}

	public function testStatus(): void {
		$this->http->queue(200, '{"access_token":"tok-1"}');
		$this->http->queue(200, '{"situacao":"EM_PROCESSAMENTO"}');
		$this->http->queue(200, '{"situacao":"ERRO","codigoErro":"ERRO_INTERNO","mensagemErro":"x"}');
		self::assertSame(['status' => 'processing', 'errorCode' => null], $this->client->status('restricted', self::CREDENTIAL, 'T-1'));
		self::assertSame(['status' => 'error', 'errorCode' => 'ERRO_INTERNO'], $this->client->status('restricted', self::CREDENTIAL, 'T-1'));
		self::assertSame('https://api.receitafederal.gov.br/prr-apuracao-cbs/v2/situacao/T-1', $this->http->calls[1]['url']);
	}

	public function testDownloadFollowsTheSignedLinkWithoutTheToken(): void {
		$this->http->queue(200, '{"access_token":"tok-1"}');
		$this->http->queue(200, '{"urlAssinada":"https://files.example/signed?x=1"}');
		$this->http->queue(200, '{"apuracao":[]}');
		self::assertSame('{"apuracao":[]}', $this->client->download('production', self::CREDENTIAL, 'T-9'));
		self::assertSame('https://api.receitafederal.gov.br/apuracao-cbs/v2/download/T-9', $this->http->calls[1]['url']);
		self::assertSame(['GET', 'https://files.example/signed?x=1', []],
			[$this->http->calls[2]['method'], $this->http->calls[2]['url'], $this->http->calls[2]['headers']]);
	}

	public function testDownloadNotReadyAndInsecureLink(): void {
		$this->http->queue(200, '{"access_token":"tok-1"}');
		$this->http->queue(404, '{"codigoErro":"ARQUIVO_INDISPONIVEL"}');
		$this->http->queue(200, '{"urlAssinada":"http://files.example/signed"}');
		try {
			$this->client->download('production', self::CREDENTIAL, 'T-9');
			self::fail('expected an error');
		} catch (DomainException $e) {
			self::assertSame('rfb_file_unavailable', $e->getMessage());
		}
		$this->expectExceptionMessage('rfb_invalid_response');
		$this->client->download('production', self::CREDENTIAL, 'T-9');
	}

	public function testErrorsNeverCarryTheSecret(): void {
		$this->http->queue(500, 'secret-1');
		try {
			$this->client->request('restricted', self::CREDENTIAL, 'debitos', '11222333000181');
			self::fail('expected an error');
		} catch (DomainException $e) {
			self::assertSame('rfb_unavailable', $e->getMessage());
		}
	}
}

final class FakeTransport implements HttpTransport {
	/** @var list<array{int, string}> */
	private array $answers = [];
	/** @var list<array{method: string, url: string, headers: array<string, string>, body: ?string}> */
	public array $calls = [];
	public bool $fail = false;

	public function queue(int $status, string $body): void {
		$this->answers[] = [$status, $body];
	}

	public function post(string $url, array $headers, string $body): HttpResponse {
		return $this->answer('POST', $url, $headers, $body);
	}

	public function get(string $url, array $headers, int $timeout = self::TIMEOUT): HttpResponse {
		return $this->answer('GET', $url, $headers, null);
	}

	/** @param array<string, string> $headers */
	private function answer(string $method, string $url, array $headers, ?string $body): HttpResponse {
		$this->calls[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => $body];
		if ($this->fail) {
			throw new TransportException('down');
		}
		[$status, $text] = array_shift($this->answers) ?? throw new \LogicException('unexpected call to ' . $url);
		return new HttpResponse($status, $text);
	}
}

final class ArrayTokenCache implements TokenCache {
	/** @var array<string, string> */
	public array $values = [];
	/** @var array<string, int> */
	public array $ttl = [];

	public function get(string $key): ?string {
		return $this->values[$key] ?? null;
	}

	public function set(string $key, string $token, int $ttlSeconds): void {
		$this->values[$key] = $token;
		$this->ttl[$key] = $ttlSeconds;
	}

	public function remove(string $key): void {
		unset($this->values[$key], $this->ttl[$key]);
	}
}
