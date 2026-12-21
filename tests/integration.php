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
$t->checkModule('unknown tax regime refused', $a, $app, 'PUT', $profile, [...$valid, 'taxRegime' => 'mei'], 422,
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

// Obligations calendar from the stored profile (lucro_real cooperative at this point).
$calendar = $base . '/companies/' . $company . '/obligations';
$t->checkModule('calendar of the company', $a, $app, 'GET', $calendar . '?from=2026-10&to=2026-11', null, 200,
	static fn (array $v): bool => $v['companyId'] === $company && in_array(['id' => 'efd_reinf', 'name' => 'EFD-Reinf',
		'period' => '2026-10', 'dueDate' => '2026-11-16',
		'source' => 'IN RFB 2.043/2021, art. 6º (redação da IN RFB 2.163/2023)'], $v['obligations'], true)
		&& in_array('cooperative_regime_option', array_column($v['obligations'], 'id'), true)
		&& !in_array('irpj_csll_presumido', array_column($v['obligations'], 'id'), true));
$t->checkModule('viewer reads the calendar', $b, $app, 'GET', $calendar . '?from=2026-10&to=2026-10', null, 200);
$t->checkModule('calendar range limited', $a, $app, 'GET', $calendar . '?from=2026-01&to=2028-01', null, 422,
	static fn (array $v): bool => $v === ['error' => 'range_too_long']);
$t->checkModule('calendar needs a fiscal profile', $a, $app, 'GET',
	$base . '/companies/' . $second . '/obligations?from=2026-10&to=2026-10', null, 404,
	static fn (array $v): bool => $v === ['error' => 'profile_not_found']);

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
$t->finish();
