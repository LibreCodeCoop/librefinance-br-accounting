<?php
/**
 * SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\LibreFinanceBrAccounting\Service;

use DomainException;
use OCA\LibreFinance\PublicAPI\FinanceApi;
use OCA\LibreFinanceBrAccounting\AppInfo\Application;
use OCA\LibreFinanceBrAccounting\Domain\Cbs\CbsQuery;
use OCA\LibreFinanceBrAccounting\Domain\Cbs\CbsResultFile;
use OCA\LibreFinanceBrAccounting\ResponseDefinitions;
use OCA\LibreFinanceBrAccounting\Service\Rfb\CbsApiClient;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\Exception as DbException;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;

/**
 * CBS assisted assessment of a company: asks the Receita Federal for its
 * debits, credits, payments and acquirer payments (each an asynchronous
 * request with a ticket), follows the open requests, and keeps the items of
 * the result files (lfba_cbs_items), from which it answers the balances per
 * assessment period.
 *
 * Requests use the company's environment (restricted production unless the
 * administrator allowed production) and its Receita Integra credential.
 * The Receita accepts 4 requests a day per credential and kind, counted on
 * the Brasília calendar day; this service refuses the fifth before calling.
 *
 * @psalm-import-type LibreFinanceBrAccountingCbsRequest from ResponseDefinitions
 * @psalm-import-type LibreFinanceBrAccountingCbsRequestList from ResponseDefinitions
 * @psalm-import-type LibreFinanceBrAccountingCbsSummary from ResponseDefinitions
 * @psalm-import-type LibreFinanceBrAccountingCbsItemList from ResponseDefinitions
 */
final class CbsAssessmentService {
	public const REQUESTS = 'lfba_cbs_requests';
	public const ITEMS = 'lfba_cbs_items';
	public const OPEN = ['pending', 'processing'];
	private const ZONE = 'America/Sao_Paulo';
	private const ITEM_LIMIT = 1000;
	private const REQUEST_LIMIT = 50;
	/** Summary fields fed by the amount and the balance of each kind's items. */
	private const SUMMARY_FIELDS = [
		'debitos' => ['debitAssessed', 'debitBalance'],
		'creditos' => ['creditAssessed', 'creditBalance'],
		'pagamentos' => ['paidPrincipal', 'paidTotal'],
		'recolhimentos' => ['acquirerPrincipal', 'acquirerTotal'],
	];

	public function __construct(
		private IDBConnection $db,
		private FinanceApi $finance,
		private ProfileService $profiles,
		private CredentialService $credentials,
		private CbsApiClient $api,
		private ITimeFactory $time,
		private LoggerInterface $logger,
	) {
	}

	/**
	 * Ask for one kind of data. Needs workspace.configure and the company's
	 * CNPJ; at most one open request per kind.
	 *
	 * @return LibreFinanceBrAccountingCbsRequest
	 * @throws DomainException invalid_cbs_kind, profile_not_found, production_unavailable,
	 *         credential_not_configured, cbs_request_open, cbs_daily_limit, rfb_*
	 */
	public function request(int $spaceId, int $companyId, string $cnpj, string $kind, string $uid): array {
		$kind = CbsQuery::kind($kind);
		$profile = $this->profiles->requireConfigurable($spaceId, $companyId, $cnpj);
		$environment = $this->environment($profile);
		$credential = $this->credentials->secret($spaceId, $companyId, 'rfb_integra', $environment);
		if ($this->openRequest($spaceId, $companyId, $environment, $kind) !== null) {
			throw new DomainException('cbs_request_open');
		}
		if ($this->sentToday($spaceId, $companyId, $environment, $kind) >= CbsQuery::DAILY_LIMIT) {
			throw new DomainException('cbs_daily_limit');
		}
		$now = $this->time->getTime();
		$q = $this->db->getQueryBuilder();
		$q->insert(self::REQUESTS)->values([
			'space_id' => $q->createNamedParameter($spaceId, IQueryBuilder::PARAM_INT),
			'company_id' => $q->createNamedParameter($companyId, IQueryBuilder::PARAM_INT),
			'environment' => $q->createNamedParameter($environment),
			'kind' => $q->createNamedParameter($kind),
			'status' => $q->createNamedParameter('pending'),
			'requested_by' => $q->createNamedParameter($uid),
			'requested_at' => $q->createNamedParameter($now, IQueryBuilder::PARAM_INT),
		])->executeStatement();
		$id = $q->getLastInsertId();
		try {
			$sent = $this->api->request($environment, $credential, $kind, (string)$profile['cnpj']);
		} catch (DomainException $e) {
			$this->update($id, ['status' => 'failed', 'error_code' => $e->getMessage(), 'checked_at' => $now]);
			throw $e;
		}
		$this->update($id, ['ticket' => $sent['ticket'], 'checked_at' => $now]);
		return $this->view($this->requestRow($id) ?? throw new DomainException('concurrent_change'));
	}

	/**
	 * Follow one open request of the company now (status, then download and
	 * read the file when it is completed).
	 *
	 * @return LibreFinanceBrAccountingCbsRequest
	 * @throws DomainException profile_not_found, cbs_request_not_found, rfb_*
	 */
	public function refresh(int $spaceId, int $companyId, string $cnpj, int $requestId): array {
		$this->profiles->requireConfigurable($spaceId, $companyId, $cnpj);
		$row = $this->requestRow($requestId);
		if ($row === null || (int)$row['space_id'] !== $spaceId || (int)$row['company_id'] !== $companyId) {
			throw new DomainException('cbs_request_not_found');
		}
		$this->follow($row, true);
		return $this->view($this->requestRow($requestId) ?? throw new DomainException('cbs_request_not_found'));
	}

	/**
	 * Follow every open request (background job). Errors of one request are
	 * recorded on it and do not stop the others.
	 *
	 * @return int requests checked
	 */
	public function refreshOpen(int $limit = 20): int {
		$q = $this->db->getQueryBuilder();
		$q->select('*')->from(self::REQUESTS)
			->where($q->expr()->in('status', $q->createNamedParameter(self::OPEN, IQueryBuilder::PARAM_STR_ARRAY)))
			->andWhere($q->expr()->isNotNull('ticket'))
			->orderBy('checked_at', 'ASC')->addOrderBy('id', 'ASC')
			->setMaxResults($limit);
		$rows = $q->executeQuery()->fetchAllAssociative();
		foreach ($rows as $row) {
			try {
				$this->follow($row, false);
			} catch (\Throwable $e) {
				$this->logger->warning('CBS request {id} could not be followed: {error}',
					['id' => (int)$row['id'], 'error' => $e instanceof DomainException ? $e->getMessage() : $e::class]);
			}
		}
		return count($rows);
	}

	/** @return LibreFinanceBrAccountingCbsRequestList */
	public function list(int $spaceId, int $companyId): array {
		$this->finance->requireModule($spaceId, Application::APP_ID);
		$q = $this->db->getQueryBuilder();
		$q->select('*')->from(self::REQUESTS)
			->where($q->expr()->eq('space_id', $q->createNamedParameter($spaceId, IQueryBuilder::PARAM_INT)))
			->andWhere($q->expr()->eq('company_id', $q->createNamedParameter($companyId, IQueryBuilder::PARAM_INT)))
			->orderBy('id', 'DESC')->setMaxResults(self::REQUEST_LIMIT);
		return ['requests' => array_map($this->view(...), $q->executeQuery()->fetchAllAssociative())];
	}

	/**
	 * Totals per assessment period of the company's environment, from the
	 * items received so far.
	 *
	 * @return LibreFinanceBrAccountingCbsSummary
	 * @throws DomainException profile_not_found
	 */
	public function summary(int $spaceId, int $companyId): array {
		$this->finance->requireModule($spaceId, Application::APP_ID);
		$profile = $this->profiles->row($spaceId, $companyId) ?? throw new DomainException('profile_not_found');
		$environment = (string)$profile['environment'] === 'production' ? 'production' : 'restricted';
		$q = $this->db->getQueryBuilder();
		$q->select('period', 'kind')
			->selectAlias($q->func()->sum('amount'), 'amount')
			->selectAlias($q->func()->sum('balance'), 'balance')
			->selectAlias($q->func()->count('*'), 'items')
			->from(self::ITEMS)
			->where($q->expr()->eq('space_id', $q->createNamedParameter($spaceId, IQueryBuilder::PARAM_INT)))
			->andWhere($q->expr()->eq('company_id', $q->createNamedParameter($companyId, IQueryBuilder::PARAM_INT)))
			->andWhere($q->expr()->eq('environment', $q->createNamedParameter($environment)))
			->groupBy('period', 'kind')
			->orderBy('period', 'DESC');
		$periods = [];
		foreach ($q->executeQuery()->fetchAllAssociative() as $row) {
			$period = (string)$row['period'];
			$periods[$period] ??= self::emptyPeriod($period);
			[$amountField, $balanceField] = self::SUMMARY_FIELDS[(string)$row['kind']] ?? self::SUMMARY_FIELDS['recolhimentos'];
			$periods[$period][$amountField] = (int)$row['amount'];
			$periods[$period][$balanceField] = (int)$row['balance'];
		}
		return [
			'companyId' => $companyId,
			'environment' => $environment,
			'periods' => array_values($periods),
			'lastCompleted' => $this->lastCompleted($spaceId, $companyId, $environment),
		];
	}

	/**
	 * Items of one kind and period, for the detail of a balance.
	 *
	 * @return LibreFinanceBrAccountingCbsItemList
	 * @throws DomainException invalid_cbs_kind, invalid_month, profile_not_found
	 */
	public function items(int $spaceId, int $companyId, string $kind, string $period): array {
		$this->finance->requireModule($spaceId, Application::APP_ID);
		$kind = CbsQuery::kind($kind);
		if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period) !== 1) {
			throw new DomainException('invalid_month');
		}
		$profile = $this->profiles->row($spaceId, $companyId) ?? throw new DomainException('profile_not_found');
		$environment = (string)$profile['environment'] === 'production' ? 'production' : 'restricted';
		$q = $this->db->getQueryBuilder();
		$q->select('*')->from(self::ITEMS)
			->where($q->expr()->eq('space_id', $q->createNamedParameter($spaceId, IQueryBuilder::PARAM_INT)))
			->andWhere($q->expr()->eq('company_id', $q->createNamedParameter($companyId, IQueryBuilder::PARAM_INT)))
			->andWhere($q->expr()->eq('environment', $q->createNamedParameter($environment)))
			->andWhere($q->expr()->eq('kind', $q->createNamedParameter($kind)))
			->andWhere($q->expr()->eq('period', $q->createNamedParameter($period)))
			->orderBy('item_date', 'ASC')->addOrderBy('id', 'ASC')
			->setMaxResults(self::ITEM_LIMIT + 1);
		$rows = $q->executeQuery()->fetchAllAssociative();
		$truncated = count($rows) > self::ITEM_LIMIT;
		return [
			'kind' => $kind,
			'period' => $period,
			'items' => array_map(static fn (array $row): array => [
				'amount' => (int)$row['amount'],
				'balance' => (int)$row['balance'],
				'origin' => $row['origin'] === null ? null : (int)$row['origin'],
				'document' => $row['document'] === null ? null : (int)$row['document'],
				'documentKey' => $row['document_key'] === null ? null : (string)$row['document_key'],
				'date' => $row['item_date'] === null ? null : (string)$row['item_date'],
				'data' => self::decode((string)$row['data']),
			], array_slice($rows, 0, self::ITEM_LIMIT)),
			'truncated' => $truncated,
		];
	}

	/**
	 * Store the items of a result file. Public for the tests of the
	 * incremental replacement; the API path goes through follow().
	 *
	 * @param array<string, mixed> $request row of lfba_cbs_requests
	 * @return int items in the file
	 * @throws DomainException invalid_cbs_file
	 */
	public function storeFile(array $request, string $json): int {
		$file = CbsResultFile::parse((string)$request['kind'], $json);
		$now = $this->time->getTime();
		$this->db->beginTransaction();
		try {
			foreach ($file['items'] as $item) {
				$this->upsertItem($request, $item, $now);
			}
			$this->db->commit();
		} catch (\Throwable $e) {
			$this->db->rollBack();
			throw $e;
		}
		return count($file['items']);
	}

	/** @param array<string, mixed> $row */
	private function follow(array $row, bool $rethrow): void {
		if (!in_array((string)$row['status'], self::OPEN, true) || $row['ticket'] === null) {
			return;
		}
		$id = (int)$row['id'];
		$environment = (string)$row['environment'];
		$now = $this->time->getTime();
		try {
			if ($environment === 'production' && !$this->profiles->productionAllowed()) {
				throw new DomainException('production_unavailable');
			}
			$credential = $this->credentials->secret((int)$row['space_id'], (int)$row['company_id'], 'rfb_integra', $environment);
			$status = $this->api->status($environment, $credential, (string)$row['ticket']);
			if ($status['status'] !== 'completed') {
				$this->update($id, ['status' => $status['status'], 'error_code' => $status['errorCode'], 'checked_at' => $now]);
				return;
			}
			$json = $this->api->download($environment, $credential, (string)$row['ticket']);
			$count = $this->storeFile($row, $json);
			$this->update($id, ['status' => 'completed', 'error_code' => null, 'items' => $count,
				'checked_at' => $now, 'completed_at' => $now]);
		} catch (DomainException $e) {
			// Transient: the request stays open with the last error; the file is kept 48 hours.
			$this->update($id, ['error_code' => $e->getMessage(), 'checked_at' => $now]);
			if ($rethrow) {
				throw $e;
			}
		}
	}

	/**
	 * @param array<string, mixed> $request
	 * @param array{key: string, period: string, amount: int, balance: int, origin: ?int, document: ?int,
	 *         documentKey: ?string, date: ?string, data: array<string, mixed>} $item
	 */
	private function upsertItem(array $request, array $item, int $now): void {
		$values = [
			'period' => [$item['period'], IQueryBuilder::PARAM_STR],
			'amount' => [$item['amount'], IQueryBuilder::PARAM_INT],
			'balance' => [$item['balance'], IQueryBuilder::PARAM_INT],
			'origin' => [$item['origin'], $item['origin'] === null ? IQueryBuilder::PARAM_NULL : IQueryBuilder::PARAM_INT],
			'document' => [$item['document'], $item['document'] === null ? IQueryBuilder::PARAM_NULL : IQueryBuilder::PARAM_INT],
			'document_key' => [$item['documentKey'] === null ? null : substr($item['documentKey'], 0, 100),
				$item['documentKey'] === null ? IQueryBuilder::PARAM_NULL : IQueryBuilder::PARAM_STR],
			'item_date' => [$item['date'] === null ? null : substr($item['date'], 0, 32),
				$item['date'] === null ? IQueryBuilder::PARAM_NULL : IQueryBuilder::PARAM_STR],
			'data' => [json_encode($item['data'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), IQueryBuilder::PARAM_STR],
			'request_id' => [(int)$request['id'], IQueryBuilder::PARAM_INT],
			'updated_at' => [$now, IQueryBuilder::PARAM_INT],
		];
		$key = [
			'space_id' => [(int)$request['space_id'], IQueryBuilder::PARAM_INT],
			'company_id' => [(int)$request['company_id'], IQueryBuilder::PARAM_INT],
			'environment' => [(string)$request['environment'], IQueryBuilder::PARAM_STR],
			'kind' => [(string)$request['kind'], IQueryBuilder::PARAM_STR],
			'item_key' => [$item['key'], IQueryBuilder::PARAM_STR],
		];
		$update = $this->db->getQueryBuilder();
		$update->update(self::ITEMS);
		foreach ($values as $column => [$value, $type]) {
			$update->set($column, $update->createNamedParameter($value, $type));
		}
		foreach ($key as $column => [$value, $type]) {
			$update->andWhere($update->expr()->eq($column, $update->createNamedParameter($value, $type)));
		}
		if ($update->executeStatement() > 0) {
			return;
		}
		$insert = $this->db->getQueryBuilder();
		$insert->insert(self::ITEMS);
		foreach ($key + $values as $column => [$value, $type]) {
			$insert->setValue($column, $insert->createNamedParameter($value, $type));
		}
		try {
			$insert->executeStatement();
		} catch (DbException $e) {
			if ($e->getReason() !== DbException::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
				throw $e;
			}
			throw new DomainException('concurrent_change', previous: $e);
		}
	}

	/** @param array<string, mixed> $profile */
	private function environment(array $profile): string {
		$environment = (string)$profile['environment'] === 'production' ? 'production' : 'restricted';
		if ($environment === 'production' && !$this->profiles->productionAllowed()) {
			throw new DomainException('production_unavailable');
		}
		return $environment;
	}

	/** @return array<string, mixed>|null */
	private function openRequest(int $spaceId, int $companyId, string $environment, string $kind): ?array {
		$q = $this->db->getQueryBuilder();
		$q->select('*')->from(self::REQUESTS);
		$this->whereCompanyKind($q, $spaceId, $companyId, $environment, $kind);
		$q->andWhere($q->expr()->in('status', $q->createNamedParameter(self::OPEN, IQueryBuilder::PARAM_STR_ARRAY)))
			->setMaxResults(1);
		$row = $q->executeQuery()->fetchAssociative();
		return $row === false ? null : $row;
	}

	/** Requests that reached the Receita (they have a ticket) since 00:00 in Brasília. */
	private function sentToday(int $spaceId, int $companyId, string $environment, string $kind): int {
		$zone = new \DateTimeZone(self::ZONE);
		$midnight = (new \DateTimeImmutable('@' . $this->time->getTime()))->setTimezone($zone)->setTime(0, 0)->getTimestamp();
		$q = $this->db->getQueryBuilder();
		$q->select($q->func()->count('*', 'n'))->from(self::REQUESTS);
		$this->whereCompanyKind($q, $spaceId, $companyId, $environment, $kind);
		$q->andWhere($q->expr()->isNotNull('ticket'))
			->andWhere($q->expr()->gte('requested_at', $q->createNamedParameter($midnight, IQueryBuilder::PARAM_INT)));
		return (int)$q->executeQuery()->fetchOne();
	}

	private function lastCompleted(int $spaceId, int $companyId, string $environment): ?int {
		$q = $this->db->getQueryBuilder();
		$q->select($q->func()->max('completed_at'))->from(self::REQUESTS)
			->where($q->expr()->eq('space_id', $q->createNamedParameter($spaceId, IQueryBuilder::PARAM_INT)))
			->andWhere($q->expr()->eq('company_id', $q->createNamedParameter($companyId, IQueryBuilder::PARAM_INT)))
			->andWhere($q->expr()->eq('environment', $q->createNamedParameter($environment)))
			->andWhere($q->expr()->eq('status', $q->createNamedParameter('completed')));
		$value = $q->executeQuery()->fetchOne();
		return $value === null || $value === false ? null : (int)$value;
	}

	private function whereCompanyKind(IQueryBuilder $q, int $spaceId, int $companyId, string $environment, string $kind): void {
		$q->where($q->expr()->eq('space_id', $q->createNamedParameter($spaceId, IQueryBuilder::PARAM_INT)))
			->andWhere($q->expr()->eq('company_id', $q->createNamedParameter($companyId, IQueryBuilder::PARAM_INT)))
			->andWhere($q->expr()->eq('environment', $q->createNamedParameter($environment)))
			->andWhere($q->expr()->eq('kind', $q->createNamedParameter($kind)));
	}

	/** @return array<string, mixed>|null */
	public function requestRow(int $id): ?array {
		$q = $this->db->getQueryBuilder();
		$q->select('*')->from(self::REQUESTS)
			->where($q->expr()->eq('id', $q->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
		$row = $q->executeQuery()->fetchAssociative();
		return $row === false ? null : $row;
	}

	/** @param array<string, int|string|null> $values */
	private function update(int $id, array $values): void {
		$q = $this->db->getQueryBuilder();
		$q->update(self::REQUESTS);
		foreach ($values as $column => $value) {
			$q->set($column, $q->createNamedParameter($value, match (true) {
				$value === null => IQueryBuilder::PARAM_NULL,
				is_int($value) => IQueryBuilder::PARAM_INT,
				default => IQueryBuilder::PARAM_STR,
			}));
		}
		$q->where($q->expr()->eq('id', $q->createNamedParameter($id, IQueryBuilder::PARAM_INT)))->executeStatement();
	}

	/** @return array<string, mixed> */
	private static function decode(string $json): array {
		try {
			$value = json_decode($json, true, 32, JSON_THROW_ON_ERROR);
		} catch (\JsonException) {
			return [];
		}
		return is_array($value) ? $value : [];
	}

	/**
	 * @return array{period: string, debitAssessed: int, debitBalance: int, creditAssessed: int, creditBalance: int,
	 *         paidPrincipal: int, paidTotal: int, acquirerPrincipal: int, acquirerTotal: int}
	 */
	private static function emptyPeriod(string $period): array {
		return ['period' => $period, 'debitAssessed' => 0, 'debitBalance' => 0, 'creditAssessed' => 0,
			'creditBalance' => 0, 'paidPrincipal' => 0, 'paidTotal' => 0, 'acquirerPrincipal' => 0, 'acquirerTotal' => 0];
	}

	/**
	 * @param array<string, mixed> $row
	 * @return LibreFinanceBrAccountingCbsRequest
	 */
	private function view(array $row): array {
		$status = (string)$row['status'];
		$kind = (string)$row['kind'];
		return [
			'id' => (int)$row['id'],
			'kind' => in_array($kind, CbsQuery::KINDS, true) ? $kind : 'debitos',
			'environment' => (string)$row['environment'] === 'production' ? 'production' : 'restricted',
			'status' => in_array($status, ['pending', 'processing', 'completed', 'error', 'expired', 'failed'], true) ? $status : 'error',
			'errorCode' => $row['error_code'] === null ? null : (string)$row['error_code'],
			'items' => $row['items'] === null ? null : (int)$row['items'],
			'requestedBy' => (string)$row['requested_by'],
			'requestedAt' => (int)$row['requested_at'],
			'checkedAt' => $row['checked_at'] === null ? null : (int)$row['checked_at'],
			'completedAt' => $row['completed_at'] === null ? null : (int)$row['completed_at'],
		];
	}
}
