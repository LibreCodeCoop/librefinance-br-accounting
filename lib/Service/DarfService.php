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
use OCA\LibreFinanceBrAccounting\Domain\Cbs\CbsMonthlyPosting;
use OCA\LibreFinanceBrAccounting\Domain\Cbs\DarfFile;
use OCA\LibreFinanceBrAccounting\ResponseDefinitions;
use OCA\LibreFinanceBrAccounting\Service\Rfb\CbsApiClient;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;

/**
 * DARF of the company's own CBS (PCONT) through the assisted assessment
 * API: asks for it (whole balance of a period, or part of it), follows the
 * request and keeps the DARF the Receita generated, with its Pix code, bar
 * code, PDF link, deadline and amounts. Paying it is the finance team's
 * step; the payment comes back in the "pagamentos" file of the assessment.
 *
 * @psalm-import-type LibreFinanceBrAccountingDarf from ResponseDefinitions
 * @psalm-import-type LibreFinanceBrAccountingDarfList from ResponseDefinitions
 */
final class DarfService {
	public const TABLE = 'lfba_darfs';
	private const LIST_LIMIT = 50;

	public function __construct(
		private IDBConnection $db,
		private FinanceApi $finance,
		private ProfileService $profiles,
		private CredentialService $credentials,
		private CbsApiClient $api,
		private ITimeFactory $time,
		private LoggerInterface $logger,
		private CollectionStart $start,
	) {
	}

	/**
	 * Ask for the DARF of a period (workspace.configure). At most one open
	 * request per period. In production, no DARF for a period before the
	 * start of the collection (nothing is due).
	 *
	 * @return LibreFinanceBrAccountingDarf
	 * @throws DomainException invalid_month, invalid_amount, profile_not_found, production_unavailable,
	 *         credential_not_configured, darf_request_open, before_collection_start, rfb_*
	 */
	public function request(int $spaceId, int $companyId, string $cnpj, string $period, ?int $partialCents, string $uid): array {
		CbsMonthlyPosting::period($period);
		if ($partialCents !== null && $partialCents <= 0) {
			throw new DomainException('invalid_amount');
		}
		$profile = $this->profiles->requireConfigurable($spaceId, $companyId, $cnpj);
		$environment = $this->environment($profile);
		if ($environment === 'production' && !CbsMonthlyPosting::postable($period, $this->start->period())) {
			throw new DomainException('before_collection_start');
		}
		$credential = $this->credentials->secret($spaceId, $companyId, 'rfb_integra', $environment);
		if ($this->openFor($spaceId, $companyId, $environment, $period)) {
			throw new DomainException('darf_request_open');
		}
		$now = $this->time->getTime();
		$q = $this->db->getQueryBuilder();
		$q->insert(self::TABLE)->values([
			'space_id' => $q->createNamedParameter($spaceId, IQueryBuilder::PARAM_INT),
			'company_id' => $q->createNamedParameter($companyId, IQueryBuilder::PARAM_INT),
			'environment' => $q->createNamedParameter($environment),
			'period' => $q->createNamedParameter($period),
			'partial_amount' => $q->createNamedParameter($partialCents, $partialCents === null ? IQueryBuilder::PARAM_NULL : IQueryBuilder::PARAM_INT),
			'status' => $q->createNamedParameter('pending'),
			'requested_by' => $q->createNamedParameter($uid),
			'requested_at' => $q->createNamedParameter($now, IQueryBuilder::PARAM_INT),
		])->executeStatement();
		$id = $q->getLastInsertId();
		try {
			$sent = $this->api->requestDarf($environment, $credential, (string)$profile['cnpj'], $period, $partialCents);
		} catch (DomainException $e) {
			$this->update($id, ['status' => 'failed', 'error_code' => $e->getMessage(), 'checked_at' => $now]);
			throw $e;
		}
		$this->update($id, ['ticket' => $sent['ticket'], 'checked_at' => $now]);
		return self::view($this->row($id) ?? throw new DomainException('concurrent_change'));
	}

	/**
	 * Follow one open DARF request now.
	 *
	 * @return LibreFinanceBrAccountingDarf
	 * @throws DomainException profile_not_found, darf_not_found, rfb_*
	 */
	public function refresh(int $spaceId, int $companyId, string $cnpj, int $id): array {
		$this->profiles->requireConfigurable($spaceId, $companyId, $cnpj);
		$row = $this->row($id);
		if ($row === null || (int)$row['space_id'] !== $spaceId || (int)$row['company_id'] !== $companyId) {
			throw new DomainException('darf_not_found');
		}
		$this->follow($row, true);
		return self::view($this->row($id) ?? throw new DomainException('darf_not_found'));
	}

	/** Follow every open DARF request (background job); never sends a new one. */
	public function refreshOpen(int $limit = 20): int {
		$q = $this->db->getQueryBuilder();
		$q->select('*')->from(self::TABLE)
			->where($q->expr()->in('status', $q->createNamedParameter(CbsAssessmentService::OPEN, IQueryBuilder::PARAM_STR_ARRAY)))
			->andWhere($q->expr()->isNotNull('ticket'))
			->orderBy('checked_at', 'ASC')->addOrderBy('id', 'ASC')
			->setMaxResults($limit);
		$rows = $q->executeQuery()->fetchAllAssociative();
		foreach ($rows as $row) {
			try {
				$this->follow($row, false);
			} catch (\Throwable $e) {
				$this->logger->warning('CBS DARF request {id} could not be followed: {error}',
					['id' => (int)$row['id'], 'error' => $e instanceof DomainException ? $e->getMessage() : $e::class]);
			}
		}
		return count($rows);
	}

	/** @return LibreFinanceBrAccountingDarfList */
	public function list(int $spaceId, int $companyId): array {
		$this->finance->requireModule($spaceId, Application::APP_ID);
		$q = $this->db->getQueryBuilder();
		$q->select('*')->from(self::TABLE)
			->where($q->expr()->eq('space_id', $q->createNamedParameter($spaceId, IQueryBuilder::PARAM_INT)))
			->andWhere($q->expr()->eq('company_id', $q->createNamedParameter($companyId, IQueryBuilder::PARAM_INT)))
			->orderBy('id', 'DESC')->setMaxResults(self::LIST_LIMIT);
		return ['darfs' => array_map(self::view(...), $q->executeQuery()->fetchAllAssociative())];
	}

	/** @param array<string, mixed> $row */
	private function follow(array $row, bool $rethrow): void {
		if (!in_array((string)$row['status'], CbsAssessmentService::OPEN, true) || $row['ticket'] === null) {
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
			$file = DarfFile::parse($this->api->download($environment, $credential, (string)$row['ticket']));
			$this->update($id, [
				'status' => 'completed',
				'error_code' => $file['generated'] ? null : $file['code'],
				'result_code' => $file['code'],
				'message' => $file['message'],
				'pix_code' => $file['pixCode'],
				'barcode' => $file['barcode'],
				'pdf_url' => $file['pdfUrl'],
				'due_date' => $file['dueDate'],
				'principal' => $file['principal'],
				'fine' => $file['fine'],
				'interest' => $file['interest'],
				'total' => $file['total'],
				'checked_at' => $now,
				'completed_at' => $now,
			]);
		} catch (DomainException $e) {
			// Transient: the request stays open with the last error; the file is kept 48 hours.
			$this->update($id, ['error_code' => $e->getMessage(), 'checked_at' => $now]);
			if ($rethrow) {
				throw $e;
			}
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

	private function openFor(int $spaceId, int $companyId, string $environment, string $period): bool {
		$q = $this->db->getQueryBuilder();
		$q->select('id')->from(self::TABLE)
			->where($q->expr()->eq('space_id', $q->createNamedParameter($spaceId, IQueryBuilder::PARAM_INT)))
			->andWhere($q->expr()->eq('company_id', $q->createNamedParameter($companyId, IQueryBuilder::PARAM_INT)))
			->andWhere($q->expr()->eq('environment', $q->createNamedParameter($environment)))
			->andWhere($q->expr()->eq('period', $q->createNamedParameter($period)))
			->andWhere($q->expr()->in('status', $q->createNamedParameter(CbsAssessmentService::OPEN, IQueryBuilder::PARAM_STR_ARRAY)))
			->setMaxResults(1);
		return $q->executeQuery()->fetchOne() !== false;
	}

	/** @return array<string, mixed>|null */
	private function row(int $id): ?array {
		$q = $this->db->getQueryBuilder();
		$q->select('*')->from(self::TABLE)->where($q->expr()->eq('id', $q->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
		$row = $q->executeQuery()->fetchAssociative();
		return $row === false ? null : $row;
	}

	/** @param array<string, int|string|null> $values */
	private function update(int $id, array $values): void {
		$q = $this->db->getQueryBuilder();
		$q->update(self::TABLE);
		foreach ($values as $column => $value) {
			$q->set($column, $q->createNamedParameter($value, match (true) {
				$value === null => IQueryBuilder::PARAM_NULL,
				is_int($value) => IQueryBuilder::PARAM_INT,
				default => IQueryBuilder::PARAM_STR,
			}));
		}
		$q->where($q->expr()->eq('id', $q->createNamedParameter($id, IQueryBuilder::PARAM_INT)))->executeStatement();
	}

	/**
	 * @param array<string, mixed> $row
	 * @return LibreFinanceBrAccountingDarf
	 */
	private static function view(array $row): array {
		$status = (string)$row['status'];
		$int = static fn (mixed $v): ?int => $v === null ? null : (int)$v;
		$str = static fn (mixed $v): ?string => $v === null ? null : (string)$v;
		return [
			'id' => (int)$row['id'],
			'environment' => (string)$row['environment'] === 'production' ? 'production' : 'restricted',
			'period' => (string)$row['period'],
			'partialAmount' => $int($row['partial_amount']),
			'status' => in_array($status, ['pending', 'processing', 'completed', 'error', 'expired', 'failed'], true) ? $status : 'error',
			'errorCode' => $str($row['error_code']),
			'generated' => (string)($row['result_code'] ?? '') === 'DARF_GERADO',
			'message' => $str($row['message']),
			'pixCode' => $str($row['pix_code']),
			'barcode' => $str($row['barcode']),
			'pdfUrl' => $str($row['pdf_url']),
			'dueDate' => $str($row['due_date']),
			'principal' => $int($row['principal']),
			'fine' => $int($row['fine']),
			'interest' => $int($row['interest']),
			'total' => $int($row['total']),
			'requestedBy' => (string)$row['requested_by'],
			'requestedAt' => (int)$row['requested_at'],
			'completedAt' => $int($row['completed_at']),
		];
	}
}
