<?php
/**
 * SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);
// Installed-Nextcloud suite: run from apps/librefinance_br_accounting with LibreFinance and this app
// enabled, as the LibreFinance core integration suites run (TestHarness, synthetic users
// lfmaintestA/lfmaintestB). Synthetic data only; nothing is sent to any government service.
if (!defined('OC_CONSOLE')) {
	define('OC_CONSOLE', 1);
}
require_once dirname(__DIR__, 3) . '/lib/base.php';
require_once dirname(__DIR__, 2) . '/librefinance/tests/integration/TestHarness.php';

use LibreFinance\Tests\Integration\TestHarness;
use OCA\LibreFinance\PublicAPI\FinanceApi;
use OCA\LibreFinanceBrAccounting\Http\HttpResponse;
use OCA\LibreFinanceBrAccounting\Http\HttpTransport;
use OCA\LibreFinanceBrAccounting\Http\TokenCache;
use OCA\LibreFinanceBrAccounting\Service\CbsAssessmentService;
use OCA\LibreFinanceBrAccounting\Service\ProfileService;
use OCA\LibreFinanceBrAccounting\Service\Rfb\CbsApiClient;
use OCA\LibreFinanceBrAccounting\Service\CredentialService;
use OCP\Security\ICredentialsManager;

$t = new TestHarness();
$a = 'lfmaintestA';
$b = 'lfmaintestB';
$app = 'librefinance_br_accounting';
$tag = bin2hex(random_bytes(4));
$cnpj = static function (): string {
	$body = sprintf('%08d0001', random_int(10000000, 99999999));
	foreach ([[5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2], [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]] as $weights) {
		$sum = 0;
		foreach ($weights as $i => $w) {
			$sum += (int)$body[$i] * $w;
		}
		$rest = $sum % 11;
		$body .= (string)($rest < 2 ? 0 : 11 - $rest);
	}
	return $body;
};

$space = $t->check('create synthetic workspace', $a, 'POST', '/spaces',
	['name' => 'Synthetic BR accounting ' . $tag, 'kind' => 'organization', 'currency' => 'BRL'], 201);
$spaceId = (int)$space['id'];
$base = '/spaces/' . $spaceId;
$t->check('module is discovered by the core', $a, 'GET', $base . '/modules', null, 200,
	static fn (array $v): bool => count(array_filter($v['modules'] ?? [],
		static fn (array $m): bool => $m['id'] === $app)) === 1);
$t->check('disable module', $a, 'PUT', $base . '/modules/' . $app, ['enabled' => false], 200);
$t->checkModule('module disabled: profiles refused', $a, $app, 'GET', $base . '/profiles', null, 403,
	static fn (array $v): bool => $v === ['error' => 'module_disabled']);
$t->check('enable module', $a, 'PUT', $base . '/modules/' . $app, ['enabled' => true], 200);

$taxId = $cnpj();
$otherTaxId = $cnpj();
$company = (int)$t->check('register synthetic company', $a, 'POST', $base . '/companies',
	['legalName' => 'Synthetic Cooperative ' . $tag, 'country' => 'BR', 'taxId' => $taxId], 201)['id'];
$second = (int)$t->check('register second synthetic company', $a, 'POST', $base . '/companies',
	['legalName' => 'Synthetic Second ' . $tag, 'country' => 'BR', 'taxId' => $otherTaxId], 201)['id'];

$profiles = $base . '/profiles';
$profile = $base . '/companies/' . $company . '/profile';
$t->checkModule('no profiles yet, production not allowed', $a, $app, 'GET', $profiles, null, 200,
	static fn (array $v): bool => $v === ['profiles' => [], 'productionAvailable' => false]);
$valid = ['cnpj' => $taxId, 'taxRegime' => 'lucro_presumido', 'cooperative' => true,
	'cooperativeRegimeYear' => 2027, 'environment' => 'restricted'];
$t->checkModule('CNPJ of another company refused', $a, $app, 'PUT', $profile, [...$valid, 'cnpj' => $otherTaxId], 422,
	static fn (array $v): bool => $v === ['error' => 'issuer_company_mismatch']);
$t->checkModule('production refused without the administrator opt-in', $a, $app, 'PUT', $profile,
	[...$valid, 'environment' => 'production'], 422,
	static fn (array $v): bool => $v === ['error' => 'production_unavailable']);
$t->checkModule('unknown tax regime refused', $a, $app, 'PUT', $profile, [...$valid, 'taxRegime' => 'nanoempreendedor'], 422,
	static fn (array $v): bool => $v === ['error' => 'invalid_tax_regime']);
$t->checkModule('regime year needs a cooperative', $a, $app, 'PUT', $profile, [...$valid, 'cooperative' => false], 422,
	static fn (array $v): bool => $v === ['error' => 'cooperative_regime_requires_cooperative']);
$t->checkModule('save cooperative profile', $a, $app, 'PUT', $profile, $valid, 200,
	static fn (array $v): bool => $v['companyId'] === $company && $v['cnpj'] === $taxId
		&& $v['taxRegime'] === 'lucro_presumido' && $v['cooperative'] === true
		&& $v['cooperativeRegimeYear'] === 2027 && $v['environment'] === 'restricted' && $v['updatedBy'] === $a);
$t->checkModule('update the profile in place', $a, $app, 'PUT', $profile,
	[...$valid, 'taxRegime' => 'lucro_real', 'cooperativeRegimeYear' => null], 200,
	static fn (array $v): bool => $v['taxRegime'] === 'lucro_real' && $v['cooperativeRegimeYear'] === null);
$t->checkModule('one profile listed', $a, $app, 'GET', $profiles, null, 200,
	static fn (array $v): bool => count($v['profiles']) === 1 && $v['profiles'][0]['taxRegime'] === 'lucro_real');

// Authorization: an outsider sees nothing; a viewer reads profiles but cannot configure.
$t->checkModule('outsider cannot read profiles', $b, $app, 'GET', $profiles, null, 404);
$t->check('grant viewer', $a, 'POST', $base . '/members', ['uid' => $b, 'role' => 'viewer'], 200);
$t->checkModule('viewer reads profiles', $b, $app, 'GET', $profiles, null, 200,
	static fn (array $v): bool => count($v['profiles']) === 1);
$t->checkModule('viewer cannot save a profile', $b, $app, 'PUT', $profile, $valid, 403);
$t->checkModule('viewer cannot list credentials', $b, $app, 'GET', $base . '/companies/' . $company . '/credentials',
	null, 403);

// Credentials: the secret is stored encrypted and never returned.
$credentials = $base . '/companies/' . $company . '/credentials';
$rfb = $credentials . '/rfb_integra/restricted';
$secret = 'synthetic-secret-' . bin2hex(random_bytes(16));
$t->checkModule('first credential save needs a secret', $a, $app, 'PUT', $rfb,
	['cnpj' => $taxId, 'clientId' => 'synthetic-client-1'], 422,
	static fn (array $v): bool => $v === ['error' => 'client_secret_required']);
$t->checkModule('unknown credential kind refused', $a, $app, 'PUT', $credentials . '/serpro/restricted',
	['cnpj' => $taxId, 'clientId' => 'x', 'clientSecret' => 'y'], 422,
	static fn (array $v): bool => $v === ['error' => 'invalid_credential_kind']);
$t->checkModule('company without fiscal profile refused', $a, $app, 'PUT',
	$base . '/companies/' . $second . '/credentials/rfb_integra/restricted',
	['cnpj' => $otherTaxId, 'clientId' => 'x', 'clientSecret' => 'y'], 404,
	static fn (array $v): bool => $v === ['error' => 'profile_not_found']);
$t->checkModule('save credential with secret', $a, $app, 'PUT', $rfb,
	['cnpj' => $taxId, 'clientId' => 'synthetic-client-1', 'clientSecret' => $secret], 200,
	static fn (array $v): bool => $v['clientId'] === 'synthetic-client-1' && $v['secretSet'] === true
		&& !str_contains((string)json_encode($v), $secret));
$t->checkModule('same client id keeps the secret', $a, $app, 'PUT', $rfb,
	['cnpj' => $taxId, 'clientId' => 'synthetic-client-1'], 200,
	static fn (array $v): bool => $v['secretSet'] === true);
$t->checkModule('new client id without its secret refused', $a, $app, 'PUT', $rfb,
	['cnpj' => $taxId, 'clientId' => 'synthetic-client-2'], 422,
	static fn (array $v): bool => $v === ['error' => 'client_secret_required']);
$t->checkModule('list never returns the secret', $a, $app, 'GET', $credentials, null, 200,
	static fn (array $v): bool => count($v['credentials']) === 1 && $v['credentials'][0]['kind'] === 'rfb_integra'
		&& $v['credentials'][0]['secretSet'] === true && !str_contains((string)json_encode($v), $secret));
$manager = \OCP\Server::get(ICredentialsManager::class);
$id = CredentialService::credentialId($spaceId, $company, 'rfb_integra', 'restricted');
$stored = $manager->retrieve('', $id);
$t->record('secret kept in the credentials manager', is_array($stored) && ($stored['secret'] ?? null) === $secret, 'stored');
$q = \OCP\Server::get(\OCP\IDBConnection::class)->getQueryBuilder();
$q->select('credentials')->from('storages_credentials')->where($q->expr()->eq('identifier', $q->createNamedParameter($id)));
$blob = (string)$q->executeQuery()->fetchOne();
$t->record('secret encrypted at rest', $blob !== '' && !str_contains($blob, $secret), 'blob');
$t->checkModule('delete credential', $a, $app, 'DELETE', $rfb . '?cnpj=' . $taxId, null, 200,
	static fn (array $v): bool => $v === ['deleted' => true]);
$t->record('secret removed from the credentials manager', $manager->retrieve('', $id) === null, 'removed');
$t->checkModule('no credentials left', $a, $app, 'GET', $credentials, null, 200,
	static fn (array $v): bool => $v === ['credentials' => []]);

// CBS assisted assessment. Over HTTP only the paths that never reach the Receita (the
// credential was deleted above); the full flow runs in process against a fake transport,
// so nothing is sent to any government service.
$cbs = $base . '/companies/' . $company . '/cbs';
$t->checkModule('CBS summary empty', $a, $app, 'GET', $cbs . '/summary', null, 200,
	static fn (array $v): bool => $v === ['companyId' => $company, 'environment' => 'restricted', 'periods' => [], 'lastCompleted' => null]);
$t->checkModule('viewer reads the CBS summary', $b, $app, 'GET', $cbs . '/summary', null, 200);
$t->checkModule('no CBS requests yet', $a, $app, 'GET', $cbs . '/requests', null, 200,
	static fn (array $v): bool => $v === ['requests' => []]);
$t->checkModule('unknown CBS kind refused', $a, $app, 'POST', $cbs . '/requests', ['cnpj' => $taxId, 'kind' => 'darf'], 422,
	static fn (array $v): bool => $v === ['error' => 'invalid_cbs_kind']);
$t->checkModule('CBS request needs the Receita Integra credential', $a, $app, 'POST', $cbs . '/requests',
	['cnpj' => $taxId, 'kind' => 'debitos'], 422, static fn (array $v): bool => $v === ['error' => 'credential_not_configured']);
$t->checkModule('viewer cannot send a CBS request', $b, $app, 'POST', $cbs . '/requests', ['cnpj' => $taxId, 'kind' => 'debitos'], 403);
$t->checkModule('CBS items need a valid period', $a, $app, 'GET', $cbs . '/items?kind=debitos&period=2027-13', null, 422,
	static fn (array $v): bool => $v === ['error' => 'invalid_month']);
$t->checkModule('unknown CBS request', $a, $app, 'POST', $cbs . '/requests/999999999/refresh', ['cnpj' => $taxId], 404,
	static fn (array $v): bool => $v === ['error' => 'cbs_request_not_found']);
$t->checkModule('CBS summary needs a fiscal profile', $a, $app, 'GET', $base . '/companies/' . $second . '/cbs/summary', null, 404,
	static fn (array $v): bool => $v === ['error' => 'profile_not_found']);
$t->checkModule('save synthetic credential for the CBS flow', $a, $app, 'PUT', $rfb,
	['cnpj' => $taxId, 'clientId' => 'synthetic-client-cbs', 'clientSecret' => $secret], 200);

$fake = new class implements HttpTransport {
	/** @var list<array{int, string}> */
	public array $answers = [];
	/** @var list<array{string, string}> */
	public array $calls = [];
	public function post(string $url, array $headers, string $body): HttpResponse {
		return $this->answer('POST', $url);
	}
	public function get(string $url, array $headers, int $timeout = self::TIMEOUT): HttpResponse {
		return $this->answer('GET', $url);
	}
	private function answer(string $method, string $url): HttpResponse {
		$this->calls[] = [$method, $url];
		if (!str_starts_with($url, 'https://api.receitafederal.gov.br/') && !str_starts_with($url, 'https://signed.example/')) {
			throw new \LogicException('unexpected host');
		}
		[$status, $body] = array_shift($this->answers) ?? throw new \LogicException('unexpected call');
		return new HttpResponse($status, $body);
	}
};
$tokens = new class implements TokenCache {
	/** @var array<string, string> */
	private array $values = [];
	public function get(string $key): ?string {
		return $this->values[$key] ?? null;
	}
	public function set(string $key, string $token, int $ttlSeconds): void {
		$this->values[$key] = $token;
	}
	public function remove(string $key): void {
		unset($this->values[$key]);
	}
};
\OCP\Server::get(\OCP\IUserSession::class)->setUser(\OCP\Server::get(\OCP\IUserManager::class)->get($a));
$service = new CbsAssessmentService(\OCP\Server::get(\OCP\IDBConnection::class), \OCP\Server::get(FinanceApi::class),
	\OCP\Server::get(ProfileService::class), \OCP\Server::get(CredentialService::class), new CbsApiClient($fake, $tokens),
	\OCP\Server::get(\OCP\AppFramework\Utility\ITimeFactory::class), \OCP\Server::get(\Psr\Log\LoggerInterface::class));
$attempt = static function (callable $call): string {
	try {
		$call();
		return 'ok';
	} catch (\DomainException $e) {
		return $e->getMessage();
	}
};
$debit = static fn (string $key, float $assessed, float $balance): array => ['origem' => 1, 'documento' => 2, 'chave' => $key,
	'emissao' => '2027-01-10T09:00:00-03:00', 'cbs' => ['apurado' => $assessed, 'saldoDevedor' => $balance]];
$done = static fn (array $lines, string $period = '01/2027'): array => [
	[200, '{"situacao":"CONCLUIDA"}'], [200, '{"urlAssinada":"https://signed.example/f"}'],
	[200, json_encode(['ni' => substr($taxId, 0, 8), 'apuracao' => [['pa' => $period, 'debitos' => $lines]]])],
];

$fake->answers = [[200, '{"access_token":"synthetic-token","expires_in":3600}'], [201, '{"tiqueteSolicitacao":"SYN-1","tEASegundos":60}']];
$first = $service->request($spaceId, $company, $taxId, 'debitos', $a);
$t->record('CBS request sent with the CNPJ base', $first['status'] === 'pending' && $first['environment'] === 'restricted'
	&& $fake->calls[1] === ['POST', 'https://api.receitafederal.gov.br/prr-apuracao-cbs/v2/debitos/' . substr($taxId, 0, 8)],
	'request', $first);
$t->record('one open request per kind', $attempt(fn () => $service->request($spaceId, $company, $taxId, 'debitos', $a)) === 'cbs_request_open', 'open');
$fake->answers = [[200, '{"situacao":"EM_PROCESSAMENTO"}']];
$t->record('request still processing', $service->refresh($spaceId, $company, $taxId, $first['id'])['status'] === 'processing', 'processing');
$fake->answers = $done([$debit('NFS-A', 100.0, 100.0), $debit('NFS-B', 20.5, 20.5)]);
$read = $service->refresh($spaceId, $company, $taxId, $first['id']);
$t->record('completed request file read', $read['status'] === 'completed' && $read['items'] === 2 && $read['completedAt'] !== null, 'completed', $read);
$t->checkModule('CBS balance of the period', $a, $app, 'GET', $cbs . '/summary', null, 200,
	static fn (array $v): bool => count($v['periods']) === 1 && $v['periods'][0]['period'] === '2027-01'
		&& $v['periods'][0]['debitAssessed'] === 12050 && $v['periods'][0]['debitBalance'] === 12050 && $v['lastCompleted'] !== null);

$fake->answers = [[201, '{"tiqueteSolicitacao":"SYN-2"}'], ...$done([$debit('NFS-A', 100.0, 0.0), $debit('NFS-C', 3.0, 3.0)])];
$second_ = $service->request($spaceId, $company, $taxId, 'debitos', $a);
$service->refreshOpen();
$t->record('background follow reads the incremental file', ($service->requestRow($second_['id'])['status'] ?? null) === 'completed', 'job');
$t->checkModule('incremental file replaces the same document', $a, $app, 'GET', $cbs . '/summary', null, 200,
	static fn (array $v): bool => $v['periods'][0]['debitAssessed'] === 12350 && $v['periods'][0]['debitBalance'] === 2350);
$t->checkModule('items of the period', $a, $app, 'GET', $cbs . '/items?kind=debitos&period=2027-01', null, 200,
	static fn (array $v): bool => count($v['items']) === 3 && $v['truncated'] === false
		&& in_array(['NFS-A', 10000, 0], array_map(static fn (array $i): array => [$i['documentKey'], $i['amount'], $i['balance']], $v['items']), true));

$fake->answers = [[201, '{"tiqueteSolicitacao":"SYN-3"}'], [200, '{"situacao":"ERRO","codigoErro":"ERRO_INTERNO"}']];
$third = $service->request($spaceId, $company, $taxId, 'debitos', $a);
$t->record('request error recorded', $service->refresh($spaceId, $company, $taxId, $third['id'])['errorCode'] === 'ERRO_INTERNO', 'error');
$fake->answers = [[201, '{"tiqueteSolicitacao":"SYN-4"}']];
$service->request($spaceId, $company, $taxId, 'creditos', $a);
$fake->answers = [[201, '{"tiqueteSolicitacao":"SYN-5"}'], [200, '{"situacao":"EXPIRADA","codigoErro":"EXPIRADA"}']];
$fourth = $service->request($spaceId, $company, $taxId, 'debitos', $a);
$service->refresh($spaceId, $company, $taxId, $fourth['id']);
$calls = count($fake->calls);
$t->record('fifth daily request refused before calling the Receita',
	$attempt(fn () => $service->request($spaceId, $company, $taxId, 'debitos', $a)) === 'cbs_daily_limit' && count($fake->calls) === $calls, 'limit');
$fake->answers = [[429, '']];
$t->record('refused by the Receita limit', $attempt(fn () => $service->request($spaceId, $company, $taxId, 'pagamentos', $a)) === 'rfb_rate_limited', 'rate');
$t->checkModule('CBS requests listed with their status', $a, $app, 'GET', $cbs . '/requests', null, 200,
	static fn (array $v): bool => array_column($v['requests'], 'status') === ['failed', 'expired', 'pending', 'error', 'completed', 'completed']
		&& $v['requests'][0]['errorCode'] === 'rfb_rate_limited'
		&& !str_contains((string)json_encode($v), 'synthetic-token') && !str_contains((string)json_encode($v), $secret));

// CBS DARF (PCONT), in process against the same fake transport.
$darfs = $cbs . '/darfs';
$t->checkModule('no DARF yet', $a, $app, 'GET', $darfs, null, 200, static fn (array $v): bool => $v === ['darfs' => []]);
$t->checkModule('viewer cannot ask for a DARF', $b, $app, 'POST', $darfs, ['cnpj' => $taxId, 'period' => '2027-01'], 403);
$t->checkModule('DARF needs a valid period', $a, $app, 'POST', $darfs, ['cnpj' => $taxId, 'period' => '2027-13'], 422,
	static fn (array $v): bool => $v === ['error' => 'invalid_month']);
$t->checkModule('DARF partial amount must be positive', $a, $app, 'POST', $darfs, ['cnpj' => $taxId, 'period' => '2027-01', 'amount' => 0], 422,
	static fn (array $v): bool => $v === ['error' => 'invalid_amount']);
$darfService = new \OCA\LibreFinanceBrAccounting\Service\DarfService(\OCP\Server::get(\OCP\IDBConnection::class),
	\OCP\Server::get(FinanceApi::class), \OCP\Server::get(ProfileService::class), \OCP\Server::get(CredentialService::class),
	new CbsApiClient($fake, $tokens), \OCP\Server::get(\OCP\AppFramework\Utility\ITimeFactory::class),
	\OCP\Server::get(\Psr\Log\LoggerInterface::class), \OCP\Server::get(\OCA\LibreFinanceBrAccounting\Service\CollectionStart::class));
$fake->calls = [];
$fake->answers = [[201, '{"tiqueteSolicitacao":"SYN-DARF-1","tEASegundos":10}']];
$darf = $darfService->request($spaceId, $company, $taxId, '2027-01', null, $a);
$t->record('DARF asked for the whole balance of the period', $darf['status'] === 'pending' && $darf['partialAmount'] === null
	&& ($fake->calls[0] ?? null) === ['POST', 'https://api.receitafederal.gov.br/prr-apuracao-cbs/v2/pcont/' . substr($taxId, 0, 8)], 'darf', $darf);
$t->record('one open DARF request per period', $attempt(fn () => $darfService->request($spaceId, $company, $taxId, '2027-01', 100, $a))
	=== 'darf_request_open', 'open');
$fake->answers = [[200, '{"situacao":"CONCLUIDA"}'], [200, '{"urlAssinada":"https://signed.example/darf"}'],
	[200, (string)json_encode(['tiqueteSolicitacao' => 'SYN-DARF-1', 'cdRetorno' => 'DARF_GERADO',
		'darf' => ['chavePIX' => '00020126SYNTHETICPIX', 'codigoBarras' => str_repeat('8', 48), 'linkDarfPDF' => 'https://signed.example/darf.pdf'],
		'informacoesPagamento' => ['dataMaximaPagamento' => '2027-02-25', 'valorDarfPrincipal' => 123.5, 'valorDarfMulta' => 0,
			'valorDarfJuros' => 0, 'valorDarfTotal' => 123.5]])]];
$darfService->refreshOpen();
$t->checkModule('generated DARF listed with Pix, bar code and amounts', $a, $app, 'GET', $darfs, null, 200,
	static fn (array $v): bool => count($v['darfs']) === 1 && $v['darfs'][0]['status'] === 'completed' && $v['darfs'][0]['generated'] === true
		&& $v['darfs'][0]['pixCode'] === '00020126SYNTHETICPIX' && $v['darfs'][0]['total'] === 12350 && $v['darfs'][0]['dueDate'] === '2027-02-25'
		&& !str_contains((string)json_encode($v), $secret));
$fake->answers = [[201, '{"tiqueteSolicitacao":"SYN-DARF-2"}'], [200, '{"situacao":"CONCLUIDA"}'],
	[200, '{"urlAssinada":"https://signed.example/darf2"}'], [200, '{"cdRetorno":"DADOS_DE_ENTRADA_INVALIDOS","mensagem":"Sem saldo devedor"}']];
$partial = $darfService->request($spaceId, $company, $taxId, '2027-01', 5000, $a);
$refused = $darfService->refresh($spaceId, $company, $taxId, $partial['id']);
$t->record('refused DARF keeps the reason', $refused['generated'] === false && $refused['errorCode'] === 'DADOS_DE_ENTRADA_INVALIDOS'
	&& $refused['message'] === 'Sem saldo devedor' && $refused['partialAmount'] === 5000, 'refused', $refused);
$t->checkModule('unknown DARF request', $a, $app, 'POST', $darfs . '/999999999/refresh', ['cnpj' => $taxId], 404,
	static fn (array $v): bool => $v === ['error' => 'darf_not_found']);
$t->checkModule('delete the CBS credential', $a, $app, 'DELETE', $rfb . '?cnpj=' . $taxId, null, 200);

// Obligations calendar from the stored profile (lucro_real cooperative at this point).
$calendar = $base . '/companies/' . $company . '/obligations';
$t->checkModule('calendar of the company', $a, $app, 'GET', $calendar . '?from=2026-10&to=2026-11', null, 200,
	static fn (array $v): bool => $v['companyId'] === $company && in_array(['id' => 'efd_reinf', 'name' => 'EFD-Reinf',
		'period' => '2026-10', 'dueDate' => '2026-11-16',
		'source' => 'IN RFB 2.043/2021, art. 6º (redação da IN RFB 2.163/2023)'], $v['obligations'], true)
		&& in_array('cooperative_regime_option', array_column($v['obligations'], 'id'), true)
		&& !in_array('irpj_csll_presumido', array_column($v['obligations'], 'id'), true));
$t->checkModule('viewer reads the calendar', $b, $app, 'GET', $calendar . '?from=2026-10&to=2026-10', null, 200);
$t->checkModule('no CBS/IBS deadline of a period before the collection', $a, $app, 'GET', $calendar . '?from=2027-02&to=2027-05', null, 200,
	static fn (array $v): bool => array_filter($v['obligations'], static fn (array $o): bool
		=> preg_match('/^(cbs|ibs)_/', $o['id']) === 1 && $o['period'] < '2027-03') === []
		&& in_array('cbs_estimate', array_column($v['obligations'], 'id'), true));
$t->checkModule('calendar range limited', $a, $app, 'GET', $calendar . '?from=2026-01&to=2028-01', null, 422,
	static fn (array $v): bool => $v === ['error' => 'range_too_long']);
$t->checkModule('calendar needs a fiscal profile', $a, $app, 'GET',
	$base . '/companies/' . $second . '/obligations?from=2026-10&to=2026-10', null, 404,
	static fn (array $v): bool => $v === ['error' => 'profile_not_found']);

// MEI: its own regime, deadlines and revenue against the proportional limit of the opening year.
$meiTaxId = $cnpj();
$mei = (int)$t->check('register synthetic MEI', $a, 'POST', $base . '/companies',
	['legalName' => 'Synthetic MEI ' . $tag, 'country' => 'BR', 'taxId' => $meiTaxId], 201)['id'];
$meiBase = $base . '/companies/' . $mei;
$revenue = $meiBase . '/mei/revenue';
$meiProfile = ['cnpj' => $meiTaxId, 'taxRegime' => 'mei', 'meiOpenedOn' => '2026-10-20'];
$t->checkModule('MEI needs its opening date', $a, $app, 'PUT', $meiBase . '/profile', ['cnpj' => $meiTaxId, 'taxRegime' => 'mei'], 422,
	static fn (array $v): bool => $v === ['error' => 'invalid_mei_opening']);
$t->checkModule('MEI is never a cooperative', $a, $app, 'PUT', $meiBase . '/profile', [...$meiProfile, 'cooperative' => true], 422,
	static fn (array $v): bool => $v === ['error' => 'mei_cooperative']);
$t->checkModule('MEI revenue needs a profile', $a, $app, 'GET', $revenue . '?year=2026', null, 404,
	static fn (array $v): bool => $v === ['error' => 'profile_not_found']);
$t->checkModule('save the MEI profile', $a, $app, 'PUT', $meiBase . '/profile', $meiProfile, 200,
	static fn (array $v): bool => $v['taxRegime'] === 'mei' && $v['meiOpenedOn'] === '2026-10-20' && $v['meiCargo'] === false);
$t->checkModule('MEI calendar has only the MEI obligations', $a, $app, 'GET', $meiBase . '/obligations?from=2026-10&to=2027-06', null, 200,
	static fn (array $v): bool => array_values(array_unique(array_column($v['obligations'], 'id'))) === ['das_mei', 'dasn_simei']
		&& $v['obligations'][0]['period'] === '2026-10' && $v['obligations'][0]['dueDate'] === '2026-11-23');
$t->checkModule('proportional limit of the opening year', $a, $app, 'GET', $revenue . '?year=2026', null, 200,
	static fn (array $v): bool => $v['limit'] === 2025000 && $v['annualLimit'] === 8100000 && $v['limitMonths'] === 3
		&& $v['total'] === 0 && $v['level'] === 'ok' && array_column($v['months'], 'period') === ['2026-10', '2026-11', '2026-12']
		&& $v['months'][0]['recorded'] === false && $v['months'][0]['issuedServices'] === null);
$month = ['cnpj' => $meiTaxId, 'products' => 1000000, 'services' => 620000];
$t->checkModule('record a month, products and services apart', $a, $app, 'PUT', $revenue . '/2026-10', $month, 200,
	static fn (array $v): bool => $v['products'] === 1000000 && $v['services'] === 620000 && $v['total'] === 1620000
		&& $v['level'] === 'near' && $v['months'][0]['recorded'] === true);
$t->checkModule('correct the month in place', $a, $app, 'PUT', $revenue . '/2026-10', [...$month, 'services' => 1025001], 200,
	static fn (array $v): bool => $v['total'] === 2025001 && $v['level'] === 'exceeded');
$t->checkModule('over the limit by more than 20%', $a, $app, 'PUT', $revenue . '/2026-11', ['cnpj' => $meiTaxId, 'products' => 405000, 'services' => 0], 200,
	static fn (array $v): bool => $v['total'] === 2430001 && $v['level'] === 'exceeded_over_20');
foreach ([['2026-09', $month, 'mei_before_opening'], ['2099-01', $month, 'mei_future_month'], ['2026-13', $month, 'invalid_month'],
	['2026-10', [...$month, 'services' => -1], 'invalid_revenue'], ['2026-10', [...$month, 'cnpj' => $taxId], 'issuer_company_mismatch']] as [$period, $body, $code]) {
	$t->checkModule('refused revenue: ' . $code, $a, $app, 'PUT', $revenue . '/' . $period, $body, 422,
		static fn (array $v): bool => $v === ['error' => $code]);
}
$t->checkModule('another regime has no MEI summary', $a, $app, 'GET', $base . '/companies/' . $company . '/mei/revenue?year=2026', null, 422,
	static fn (array $v): bool => $v === ['error' => 'mei_profile_required']);
$t->checkModule('viewer reads the MEI revenue', $b, $app, 'GET', $revenue . '?year=2026', null, 200,
	static fn (array $v): bool => $v['total'] === 2430001);
$t->checkModule('viewer cannot record revenue', $b, $app, 'PUT', $revenue . '/2026-12', $month, 403);
$foreign = (int)$t->check('workspace of another user', $b, 'POST', '/spaces',
	['name' => 'Synthetic other ' . $tag, 'kind' => 'organization', 'currency' => 'BRL'], 201)['id'];
$t->check('enable the module there', $b, 'PUT', '/spaces/' . $foreign . '/modules/' . $app, ['enabled' => true], 200);
$t->checkModule('outsider cannot read another workspace', $a, $app, 'GET', '/spaces/' . $foreign . '/companies/' . $mei . '/mei/revenue?year=2026', null, 404,
	static fn (array $v): bool => $v === ['error' => 'space_not_found']);
$t->checkModule('the MEI of another workspace is not found', $b, $app, 'GET', '/spaces/' . $foreign . '/companies/' . $mei . '/mei/revenue?year=2026', null, 404,
	static fn (array $v): bool => $v === ['error' => 'profile_not_found']);
$meiReader = new class($meiTaxId) implements \OCA\LibreFinanceBrAccounting\Service\FiscalDocumentReader {
	public function __construct(private string $issuer) {
	}
	public function documents(int $spaceId, string $sourceId, string $from, string $to): array {
		$row = ['direction' => 'outbound', 'status' => 'authorized', 'issuerTaxId' => $this->issuer, 'currency' => 'BRL',
			'competence' => '2026-10-31', 'totalMinor' => 12345];
		return [$row, [...$row, 'status' => 'cancelled'], [...$row, 'direction' => 'inbound'], [...$row, 'issuerTaxId' => '00000000000000'],
			[...$row, 'competence' => '2026-11-01', 'totalMinor' => 500]];
	}
};
\OCP\Server::get(\OCP\IUserSession::class)->setUser(\OCP\Server::get(\OCP\IUserManager::class)->get($a));
$meiYear = (new \OCA\LibreFinanceBrAccounting\Service\MeiRevenueService(\OCP\Server::get(\OCP\IDBConnection::class),
	\OCP\Server::get(FinanceApi::class), \OCP\Server::get(ProfileService::class), $meiReader,
	\OCP\Server::get(\OCP\AppFramework\Utility\ITimeFactory::class)))->year($spaceId, $mei, 2026);
$t->record('issued NFS-e compared per month, never added to the total', array_column($meiYear['months'], 'issuedServices') === [12345, 500, 0]
	&& $meiYear['total'] === 2430001, 'compared', $meiYear);

// CNPJ lookup: off by default; the full flow runs in process against a fake service.
$lookup = $base . '/cnpj-lookup';
$appConfig = \OCP\Server::get(\OCP\IAppConfig::class);
$appConfig->deleteKey($app, 'cnpj_lookup_url');
$t->checkModule('the CNPJ lookup is off by default', $a, $app, 'GET', $lookup, null, 200,
	static fn (array $v): bool => $v === ['enabled' => false, 'service' => null]);
$t->checkModule('no lookup while it is off', $a, $app, 'POST', $lookup, ['cnpj' => $taxId], 422,
	static fn (array $v): bool => $v === ['error' => 'cnpj_lookup_disabled']);
$t->checkModule('viewer cannot look up', $b, $app, 'POST', $lookup, ['cnpj' => $taxId], 403);
$t->checkModule('outsider cannot look up', $a, $app, 'POST', '/spaces/' . $foreign . '/cnpj-lookup', ['cnpj' => $taxId], 404);
$lookupHttp = new class implements HttpTransport {
	/** @var list<array{string, array<string, string>, int}> */
	public array $calls = [];
	/** @var list<array{int, string}|null> */
	public array $answers = [];
	public function post(string $url, array $headers, string $body): HttpResponse {
		throw new \LogicException('the lookup never posts');
	}
	public function get(string $url, array $headers, int $timeout = self::TIMEOUT): HttpResponse {
		$this->calls[] = [$url, $headers, $timeout];
		$answer = array_shift($this->answers) ?? throw new \OCA\LibreFinanceBrAccounting\Http\TransportException('slow');
		return new HttpResponse($answer[0], $answer[1]);
	}
};
$cnpjService = new \OCA\LibreFinanceBrAccounting\Service\CnpjLookupService(\OCP\Server::get(FinanceApi::class), $appConfig, $lookupHttp,
	\OCP\Server::get(\OCP\AppFramework\Utility\ITimeFactory::class));
$lookupError = static function (string $value) use ($cnpjService, $spaceId): string {
	try {
		$cnpjService->lookup($spaceId, $value);
		return '';
	} catch (\DomainException $e) {
		return $e->getMessage();
	}
};
$appConfig->setValueString($app, 'cnpj_lookup_url', 'https://cnpj.example.test/api');
try {
	$t->record('the service that receives the CNPJ is named', $cnpjService->service($spaceId) === ['enabled' => true, 'service' => 'cnpj.example.test'], 'named');
	$t->record('a CPF is never sent', $lookupError('529.982.247-25') === 'invalid_cnpj' && $lookupHttp->calls === [], 'cpf');
	$t->check('supplier with that CNPJ', $a, 'POST', $base . '/contacts', ['name' => 'Synthetic supplier', 'kind' => 'vendor', 'taxId' => $otherTaxId], 201);
	$lookupHttp->answers = [[200, (string)json_encode(['cnpj' => $otherTaxId, 'razao_social' => 'SINTETICA LTDA',
		'qsa' => [['nome_socio' => 'PESSOA SINTETICA']]])], [200, '{"message":"2026-12"}']];
	$found = $cnpjService->lookup($spaceId, $otherTaxId);
	$t->record('found, with source, dates and the existing contact', $found['legalName'] === 'SINTETICA LTDA' && $found['service'] === 'cnpj.example.test'
		&& $found['lookedUpAt'] > 0 && $found['dataDate'] === '2026-12' && array_column($found['contacts'], 'name') === ['Synthetic supplier']
		&& !str_contains((string)json_encode($found), 'PESSOA'), 'found', $found);
	$t->record('only the CNPJ leaves the server', $lookupHttp->calls === [
		['https://cnpj.example.test/api/' . $otherTaxId, ['Accept' => 'application/json'], 8],
		['https://cnpj.example.test/api/updated', ['Accept' => 'application/json'], 3]], 'calls', $lookupHttp->calls);
	foreach ([[[404, '{}'], 'cnpj_not_found'], [[429, '{}'], 'cnpj_lookup_limited'], [[503, ''], 'cnpj_lookup_unavailable'],
		[null, 'cnpj_lookup_unavailable'], [[200, '<html>'], 'cnpj_lookup_invalid']] as [$answer, $code]) {
		$lookupHttp->answers = [$answer];
		$got = $lookupError($otherTaxId);
		$t->record('lookup failure: ' . $code, $got === $code, $got);
	}
	$lookupHttp->answers = [[200, (string)json_encode(['cnpj' => $otherTaxId, 'razao_social' => 'SINTETICA LTDA'])]];
	$t->record('the date of the data is optional', $cnpjService->lookup($spaceId, $otherTaxId)['dataDate'] === null, 'optional');
} finally {
	$appConfig->deleteKey($app, 'cnpj_lookup_url');
}

// Associates of the cooperative and the associates file (synthetic, valid check digits).
$associates = $base . '/companies/' . $company . '/associates';
$q = '?cnpj=' . $taxId;
$t->checkModule('viewer cannot read associates', $b, $app, 'GET', $associates . $q, null, 403);
$t->checkModule('associate with an invalid CPF refused', $a, $app, 'POST', $associates,
	['cnpj' => $taxId, 'taxId' => '529.982.247-24', 'name' => 'Synthetic A'], 422,
	static fn (array $v): bool => $v === ['error' => 'invalid_tax_id']);
$first = $t->checkModule('add an associate', $a, $app, 'POST', $associates,
	['cnpj' => $taxId, 'taxId' => '529.982.247-25', 'name' => 'Synthetic A', 'admittedOn' => '2015-03-02'], 200,
	static fn (array $v): bool => $v['taxId'] === '52998224725' && $v['admittedOn'] === '2015-03-02');
$t->checkModule('same tax id refused', $a, $app, 'POST', $associates,
	['cnpj' => $taxId, 'taxId' => '52998224725', 'name' => 'Synthetic again'], 409);
$t->checkModule('import refuses every row when one is wrong', $a, $app, 'POST', $associates . '/import',
	['cnpj' => $taxId, 'rows' => [['taxId' => '11.222.333/0001-81', 'name' => 'Synthetic Co', 'admittedOn' => '2020-01-15'],
		['taxId' => '123', 'name' => 'Bad'], ['taxId' => '39053344705', 'name' => 'Synthetic C', 'admittedOn' => '2020-02-30']]], 422,
	static fn (array $v): bool => $v === ['error' => 'invalid_rows', 'errors' => [['row' => 2, 'error' => 'invalid_tax_id'],
		['row' => 3, 'error' => 'invalid_date']]]);
$t->checkModule('import adds the rows', $a, $app, 'POST', $associates . '/import',
	['cnpj' => $taxId, 'rows' => [['taxId' => '11.222.333/0001-81', 'name' => 'Synthetic Co', 'admittedOn' => '2020-01-15'],
		['taxId' => '39053344705', 'name' => 'Synthetic C']]], 200,
	static fn (array $v): bool => $v === ['created' => 2]);
$list = $t->checkModule('list the associates', $a, $app, 'GET', $associates . $q, null, 200,
	static fn (array $v): bool => count($v['associates']) === 3);
$missing = array_values(array_filter($list['associates'], static fn (array $r): bool => $r['taxId'] === '39053344705'))[0]['id'] ?? 0;
$file = $base . '/companies/' . $company . '/associates-file' . $q . '&date=2026-10-01';
$t->checkModule('missing admission date listed before the file', $a, $app, 'GET', $file, null, 200,
	static fn (array $v): bool => $v['content'] === null && $v['problems'] === [['id' => $missing, 'problem' => 'missing_admission_date']]);
$t->checkModule('fix the admission date', $a, $app, 'PUT', $associates . '/' . $missing,
	['cnpj' => $taxId, 'taxId' => '39053344705', 'name' => 'Synthetic C', 'admittedOn' => '2019-07-01', 'leftOn' => '2026-08-31'], 200,
	static fn (array $v): bool => $v['leftOn'] === '2026-08-31');
$t->checkModule('file of the associates on the date', $a, $app, 'GET', $file, null, 200,
	static fn (array $v): bool => $v['problems'] === [] && $v['count'] === 2
		&& $v['content'] === "REG001;11222333000181;15012020\r\nREG001;52998224725;02032015\r\nREG099;000002\r\n"
		&& $v['fileName'] === 'associados-' . $taxId . '-20261001.txt');
$t->checkModule('remove an associate', $a, $app, 'DELETE', $associates . '/' . (int)$first['id'] . $q, null, 200,
	static fn (array $v): bool => $v === ['deleted' => true]);
$t->checkModule('history keeps every change', $a, $app, 'GET', $base . '/companies/' . $company . '/associate-history' . $q,
	null, 200, static fn (array $v): bool => array_column($v['entries'], 'action') === ['deleted', 'updated', 'created', 'created', 'created']
		&& $v['entries'][1]['before']['admitted_on'] === null && $v['entries'][1]['after']['admitted_on'] === '2019-07-01'
		&& $v['entries'][0]['actor'] === $a);
$t->checkModule('a company that is not a cooperative has no associates', $a, $app, 'GET',
	$base . '/companies/' . $second . '/associates?cnpj=' . $otherTaxId, null, 404,
	static fn (array $v): bool => $v === ['error' => 'profile_not_found']);

// Referential chart of accounts as a core account scheme.
$t->check('referential scheme listed by the core', $a, 'GET', $base . '/account-schemes', null, 200,
	static fn (array $v): bool => in_array('br.rfb.referencial', array_column($v['schemes'] ?? [], 'id'), true));
$leaf = null;
foreach ($t->check('read chart', $a, 'GET', $base . '/accounts', null, 200)['accounts'] ?? [] as $row) {
	if ($row['kind'] === 'leaf' && $row['active']) {
		$leaf ??= (int)$row['id'];
	}
}
$t->check('malformed referential code refused', $a, 'POST', $base . '/account-mappings',
	['accountId' => $leaf, 'scheme' => 'br.rfb.referencial', 'code' => '1.1', 'validFrom' => '2027-01-01'], 422,
	static fn (array $v): bool => $v === ['error' => 'invalid_account_scheme_code']);
$t->check('map an account to a referential code', $a, 'POST', $base . '/account-mappings',
	['accountId' => $leaf, 'scheme' => 'br.rfb.referencial', 'code' => '1.01.01.01.01', 'validFrom' => '2027-01-01'], 201);
// Brazilian starting chart of accounts as a core template: listed, previewed, applied once.
$root = $base . '/account-templates';
$t->check('Brazilian chart template listed with this app as owner', $a, 'GET', $root, null, 200,
	static fn (array $v): bool => in_array(['br-reforma-tributaria', $app], array_map(
		static fn (array $tpl): array => [$tpl['id'], $tpl['appId']], $v['templates']), true));
$preview = $t->check('Brazilian chart preview creates every account', $a, 'POST', $root . '/br-reforma-tributaria/preview', null, 200,
	static fn (array $v): bool => count($v['create']) === count(\OCA\LibreFinanceBrAccounting\Domain\BrazilianChart::accounts()));
$t->check('viewer cannot apply the Brazilian chart', $b, 'POST', $root . '/br-reforma-tributaria/apply',
	['previewHash' => (string)($preview['digest'] ?? ''), 'confirmed' => true], 403);
$t->check('apply the Brazilian chart', $a, 'POST', $root . '/br-reforma-tributaria/apply',
	['previewHash' => (string)($preview['digest'] ?? ''), 'confirmed' => true], 201);
$t->check('CBS and IBS accounts exist after apply', $a, 'GET', $base . '/accounts', null, 200,
	static fn (array $v): bool => count(array_intersect(array_values(\OCA\LibreFinanceBrAccounting\Domain\BrazilianChart::taxRoles()),
		array_column($v['accounts'], 'code'))) === count(\OCA\LibreFinanceBrAccounting\Domain\BrazilianChart::taxRoles()));
$again = $t->check('second preview creates nothing', $a, 'POST', $root . '/br-reforma-tributaria/preview', null, 200,
	static fn (array $v): bool => $v['create'] === []);

// Monthly CBS postings (mixed model): accounts per role, production data only, from 2027 on.
$codes = [];
foreach ($t->check('read chart with the Brazilian accounts', $a, 'GET', $base . '/accounts', null, 200)['accounts'] ?? [] as $row) {
	$codes[(string)$row['code']] = (int)$row['id'];
}
$roles = \OCA\LibreFinanceBrAccounting\Domain\BrazilianChart::taxRoles();
$postingAccounts = $base . '/companies/' . $company . '/posting-accounts';
$t->checkModule('posting accounts list every role, none configured', $a, $app, 'GET', $postingAccounts, null, 200,
	static fn (array $v): bool => array_column($v['accounts'], 'role') === array_keys($roles)
		&& array_filter(array_column($v['accounts'], 'configured')) === []);
$t->checkModule('viewer cannot set posting accounts', $b, $app, 'PUT', $postingAccounts,
	['cnpj' => $taxId, 'accounts' => ['cbs_payable' => $codes[$roles['cbs_payable']]]], 403);
$t->checkModule('unknown posting role refused', $a, $app, 'PUT', $postingAccounts,
	['cnpj' => $taxId, 'accounts' => ['icms' => 1]], 422, static fn (array $v): bool => $v === ['error' => 'invalid_posting_role']);
$used = array_flip(\OCA\LibreFinanceBrAccounting\Domain\Cbs\CbsMonthlyPosting::ROLES);
$t->checkModule('set the posting accounts of the monthly CBS journals', $a, $app, 'PUT', $postingAccounts,
	['cnpj' => $taxId, 'accounts' => array_map(static fn (string $code): int => $codes[$code], array_intersect_key($roles, $used))], 200,
	static fn (array $v): bool => count(array_filter($v['accounts'], static fn (array $r): bool => $r['configured'])) === count($used)
		&& in_array(['role' => 'cbs_payable', 'accountId' => $codes[$roles['cbs_payable']], 'configured' => true,
			'suggestedCode' => $roles['cbs_payable']], $v['accounts'], true));
$postings = $base . '/companies/' . $company . '/cbs/postings';
$t->checkModule('restricted data is never posted', $a, $app, 'GET', $postings . '/2027-03', null, 200,
	static fn (array $v): bool => $v['blocker'] === 'postings_need_production' && $v['journals'] === [] && $v['posted'] === null);
$t->checkModule('posting refused in the restricted environment', $a, $app, 'POST', $postings . '/2027-03', ['cnpj' => $taxId], 422,
	static fn (array $v): bool => $v === ['error' => 'postings_need_production']);

$config = \OCP\Server::get(\OCP\IConfig::class);
$config->setSystemValue(\OCA\LibreFinanceBrAccounting\AppInfo\Application::PRODUCTION_CONFIG_KEY, true);
try {
	$t->checkModule('switch the synthetic profile to production', $a, $app, 'PUT', $profile,
		[...$valid, 'taxRegime' => 'lucro_real', 'cooperativeRegimeYear' => null, 'environment' => 'production'], 200,
		static fn (array $v): bool => $v['environment'] === 'production');
	$credit = static fn (string $key, float $appropriated, float $usedValue): array => ['origem' => 3, 'documento' => 1, 'chave' => $key,
		'cbs' => ['apurado' => $appropriated, 'apropriacao' => ['apropriado' => $appropriated,
			'utilizacao' => ['utilizado' => $usedValue, 'naoUtilizado' => ['saldoCredor' => $appropriated - $usedValue]]]]];
	$file = static fn (array $periods): string => (string)json_encode(['ni' => substr($taxId, 0, 8), 'apuracao' => array_map(
		static fn (string $pa, array $lines): array => ['pa' => $pa, 'creditos' => $lines], array_keys($periods), $periods)]);
	$request = ['id' => 0, 'space_id' => $spaceId, 'company_id' => $company, 'environment' => 'production', 'kind' => 'creditos'];
	$service->storeFile($request, $file(['12/2026' => [$credit('NFE-2026', 9.0, 9.0)],
		'03/2027' => [$credit('NFE-1', 100.0, 40.0), $credit('NFE-2', 50.5, 0.0)]]));
	$t->checkModule('informational year is not posted', $a, $app, 'GET', $postings . '/2026-12', null, 200,
		static fn (array $v): bool => $v['blocker'] === 'period_not_posted' && $v['appropriated'] === 900);
	$t->checkModule('months before the collection (March 2027) are not posted', $a, $app, 'GET', $postings . '/2027-02', null, 200,
		static fn (array $v): bool => $v['blocker'] === 'period_not_posted');
	$t->record('no DARF before the collection in production', $attempt(fn () => $darfService->request($spaceId, $company, $taxId,
		'2027-02', null, $a)) === 'before_collection_start', 'darf');
	$appConfig = \OCP\Server::get(\OCP\IAppConfig::class);
	$collection = \OCP\Server::get(\OCA\LibreFinanceBrAccounting\Service\CollectionStart::class);
	try {
		$appConfig->setValueString('librefinance_br_accounting', 'collection_start', 'March');
		$t->record('invalid collection start falls back to March 2027', $collection->period() === '2027-03', 'default');
		$appConfig->setValueString('librefinance_br_accounting', 'collection_start', '2027-01');
		$t->checkModule('the collection start is an app setting', $a, $app, 'GET', $postings . '/2027-02', null, 200,
			static fn (array $v): bool => $v['blocker'] === 'nothing_to_post');
	} finally {
		$appConfig->deleteKey('librefinance_br_accounting', 'collection_start');
	}
	$t->checkModule('preview of the monthly CBS journals', $a, $app, 'GET', $postings . '/2027-03', null, 200,
		static fn (array $v): bool => $v['blocker'] === null && $v['appropriated'] === 15050 && $v['used'] === 4000
			&& count($v['journals']) === 2 && $v['journals'][0]['date'] === '2027-03-31'
			&& $v['journals'][1]['lines'] === [['accountId' => $codes[$roles['cbs_payable']], 'debitMinor' => 4000],
				['accountId' => $codes[$roles['cbs_credit_appropriated']], 'creditMinor' => 4000]]
			&& $v['posted'] === null && $v['upToDate'] === false);
	$t->checkModule('viewer cannot post', $b, $app, 'POST', $postings . '/2027-03', ['cnpj' => $taxId], 403);
	$t->checkModule('posting needs the company CNPJ', $a, $app, 'POST', $postings . '/2027-03', ['cnpj' => $otherTaxId], 422);
	$posted = $t->checkModule('post the monthly CBS journals', $a, $app, 'POST', $postings . '/2027-03', ['cnpj' => $taxId], 200,
		static fn (array $v): bool => $v['status'] === 'posted' && $v['journals'] === 2 && $v['amount'] === 19050 && $v['postedBy'] === $a);
	$t->checkModule('same data posts nothing new', $a, $app, 'POST', $postings . '/2027-03', ['cnpj' => $taxId], 200,
		static fn (array $v): bool => $v['id'] === ($posted['id'] ?? null));
	$t->checkModule('preview shows the posting up to date', $a, $app, 'GET', $postings . '/2027-03', null, 200,
		static fn (array $v): bool => $v['upToDate'] === true && $v['posted']['id'] === ($posted['id'] ?? null));
	$service->storeFile($request, $file(['03/2027' => [$credit('NFE-1', 100.0, 100.0)]]));
	$t->checkModule('changed file makes the posting out of date', $a, $app, 'GET', $postings . '/2027-03', null, 200,
		static fn (array $v): bool => $v['upToDate'] === false && $v['used'] === 10000);
	$replaced = $t->checkModule('posting again replaces the journals', $a, $app, 'POST', $postings . '/2027-03', ['cnpj' => $taxId], 200,
		static fn (array $v): bool => $v['id'] !== ($posted['id'] ?? null) && $v['amount'] === 25050);
	$t->checkModule('postings listed with the voided one', $a, $app, 'GET', $postings, null, 200,
		static fn (array $v): bool => array_column($v['postings'], 'status') === ['posted', 'voided']
			&& $v['postings'][1]['voidedAt'] !== null);
	$q = \OCP\Server::get(\OCP\IDBConnection::class)->getQueryBuilder();
	$q->select('reversal_journal_id')->from('lf_module_journals')
		->where($q->expr()->eq('space_id', $q->createNamedParameter($spaceId, \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_INT)))
		->andWhere($q->expr()->eq('module_id', $q->createNamedParameter($app)));
	$ledger = $q->executeQuery()->fetchFirstColumn();
	$t->record('ledger keeps the replaced journals reversed', count($ledger) === 4
		&& count(array_filter($ledger, static fn ($id): bool => $id !== null)) === 2, 'ledger', $ledger);

	// CBS and IBS of each issued NFS-e. The NFS-e app is not installed here: the core path fails
	// closed, and the flow runs in process with a synthetic document source.
	$t->checkModule('set the posting accounts of the NFS-e journals', $a, $app, 'PUT', $postingAccounts,
		['cnpj' => $taxId, 'accounts' => ['sales_tax' => $codes[$roles['sales_tax']], 'ibs_payable' => $codes[$roles['ibs_payable']]]], 200);
	$core = new \OCA\LibreFinanceBrAccounting\Service\CoreFiscalDocumentReader(\OCP\Server::get(FinanceApi::class));
	$t->record('without the NFS-e source the read fails closed', in_array($attempt(fn () => $core->documents($spaceId,
		'nfse.national', '2027-03-01', '2027-03-31')), ['fiscal_source_not_found', 'core_upgrade_required'], true), 'source');
	$reader = new class implements \OCA\LibreFinanceBrAccounting\Service\FiscalDocumentReader {
		/** @var list<array<string, mixed>> */
		public array $documents = [];
		public function documents(int $spaceId, string $sourceId, string $from, string $to): array {
			return $sourceId === self::NFSE_SOURCE ? $this->documents : [];
		}
	};
	$nfse = static fn (string $key, string $status, string $issuer, array $taxes): array => ['key' => $key, 'model' => 'nfse',
		'direction' => 'outbound', 'status' => $status, 'number' => substr($key, -3), 'issuedAt' => 1805000000,
		'competence' => '2027-03-10', 'issuerTaxId' => $issuer, 'counterpartyTaxId' => null, 'totalMinor' => 100000,
		'currency' => 'BRL', 'invoiceId' => null, 'taxes' => $taxes];
	$tax = static fn (string $name, int $amount, bool $withheld = false): array => ['tax' => $name, 'baseMinor' => 100000,
		'amountMinor' => $amount, 'rate' => null, 'withheld' => $withheld, 'situation' => null, 'classification' => null];
	$postingService = new \OCA\LibreFinanceBrAccounting\Service\PostingService(\OCP\Server::get(\OCP\IDBConnection::class),
		\OCP\Server::get(FinanceApi::class), \OCP\Server::get(ProfileService::class),
		\OCP\Server::get(\OCP\AppFramework\Utility\ITimeFactory::class), $reader,
		\OCP\Server::get(\OCA\LibreFinanceBrAccounting\Service\CollectionStart::class));
	$sync = fn (): array => $postingService->syncDocuments($spaceId, $company, $taxId, '2027-03', $a);
	$reader->documents = [
		$nfse('SYN-NFSE-001', 'authorized', $taxId, [$tax('ISS', 5000), $tax('CBS', 900), $tax('IBS_UF', 100), $tax('IBS_MUN', 0)]),
		$nfse('SYN-NFSE-002', 'authorized', $taxId, [$tax('ISS', 5000)]),
		$nfse('SYN-NFSE-003', 'authorized', $otherTaxId, [$tax('CBS', 900)]),
	];
	$t->record('informational year: no NFS-e posting', $attempt(fn () => $postingService->syncDocuments($spaceId, $company, $taxId,
		'2026-12', $a)) === 'period_not_posted', 'year');
	$first = $sync();
	$t->record('NFS-e with CBS/IBS of the company posted', $first === ['period' => '2027-03', 'documents' => 3, 'posted' => 1,
		'reversed' => 0, 'unchanged' => 0], 'posted', $first);
	$again = $sync();
	$t->record('second sync changes nothing', $again['posted'] === 0 && $again['unchanged'] === 1, 'unchanged', $again);
	$reader->documents[0]['status'] = 'cancelled';
	$cancelled = $sync();
	$t->record('cancelled NFS-e reversed', $cancelled['reversed'] === 1 && $cancelled['posted'] === 0, 'cancelled', $cancelled);
	$reader->documents[0]['status'] = 'authorized';
	$t->record('the note authorized again posts anew', $sync()['posted'] === 1, 'reposted');
	$reader->documents = [];
	$t->record('a note gone from the period is reversed', $sync()['reversed'] === 1, 'gone');
	$t->checkModule('NFS-e postings listed', $a, $app, 'GET', $postings, null, 200,
		static fn (array $v): bool => array_slice(array_map(static fn (array $p): array => [$p['kind'], $p['status'], $p['amount'],
			$p['documentKey']], $v['postings']), 0, 2) === [['nfse', 'voided', 1000, 'SYN-NFSE-001'], ['nfse', 'voided', 1000, 'SYN-NFSE-001']]);
	$q = \OCP\Server::get(\OCP\IDBConnection::class)->getQueryBuilder();
	$q->select('reversal_journal_id')->from('lf_module_journals')
		->where($q->expr()->eq('space_id', $q->createNamedParameter($spaceId, \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_INT)))
		->andWhere($q->expr()->eq('module_id', $q->createNamedParameter($app)));
	$ledger = $q->executeQuery()->fetchFirstColumn();
	$t->record('ledger has every NFS-e journal reversed', count($ledger) === 6
		&& count(array_filter($ledger, static fn ($id): bool => $id !== null)) === 4, 'ledger', $ledger);
} finally {
	$config->deleteSystemValue(\OCA\LibreFinanceBrAccounting\AppInfo\Application::PRODUCTION_CONFIG_KEY);
}

// Screens of this app on the LibreFinance page (core 0.18.80+ dispatches the event).
$screensEvent = 'OCA\\LibreFinance\\PublicAPI\\LoadModuleScreensEvent';
if (class_exists($screensEvent)) {
	$event = new $screensEvent();
	\OCP\Server::get(\OCP\EventDispatcher\IEventDispatcher::class)->dispatchTyped($event);
	$t->record('the screens script is added to the LibreFinance page',
		($event->scripts()[$app] ?? null) === 'librefinance_br_accounting-screens', 'screens', $event->scripts());
}
$t->finish();
