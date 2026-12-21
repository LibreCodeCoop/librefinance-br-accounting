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
use OCA\LibreFinanceBrAccounting\Domain\BrazilianChart;
use OCA\LibreFinanceBrAccounting\Domain\Cbs\CbsMonthlyPosting;
use OCA\LibreFinanceBrAccounting\Domain\Cbs\DocumentPosting;
use OCA\LibreFinanceBrAccounting\ResponseDefinitions;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\Exception as DbException;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Postings of the CBS and IBS in the core ledger (mixed model): the CBS and
 * IBS payable of each issued NFS-e (from the core's fiscal document source),
 * and the monthly journals of the appropriated and used credits, from the
 * files of the production environment only; both from the start of the collection (CollectionStart) on. The ledger accounts
 * are configured per company and role; the Brazilian chart's codes are
 * suggested.
 *
 * Posting is idempotent per payload: the same data replays, changed data
 * voids the previous journals (native reversal) and posts new ones.
 *
 * @psalm-import-type LibreFinanceBrAccountingPostingAccounts from ResponseDefinitions
 * @psalm-import-type LibreFinanceBrAccountingCbsPostingPreview from ResponseDefinitions
 * @psalm-import-type LibreFinanceBrAccountingPosting from ResponseDefinitions
 * @psalm-import-type LibreFinanceBrAccountingPostingList from ResponseDefinitions
 * @psalm-import-type LibreFinanceBrAccountingDocumentSync from ResponseDefinitions
 */
final class PostingService {
	public const ACCOUNTS = 'lfba_posting_accounts';
	public const POSTINGS = 'lfba_postings';
	public const KIND_CBS_MONTH = 'cbs_month';
	public const KIND_NFSE = 'nfse';
	private const LIST_LIMIT = 50;

	public function __construct(
		private IDBConnection $db,
		private FinanceApi $finance,
		private ProfileService $profiles,
		private ITimeFactory $time,
		private FiscalDocumentReader $documents,
		private CollectionStart $start,
	) {
	}

	/**
	 * Ledger account per role of the company, with the code the Brazilian
	 * chart suggests.
	 *
	 * @return LibreFinanceBrAccountingPostingAccounts
	 * @throws DomainException profile_not_found
	 */
	public function accounts(int $spaceId, int $companyId): array {
		$this->finance->requireModule($spaceId, Application::APP_ID);
		$this->profiles->row($spaceId, $companyId) ?? throw new DomainException('profile_not_found');
		$configured = $this->configured($spaceId, $companyId);
		$rows = [];
		foreach (BrazilianChart::taxRoles() as $role => $code) {
			$rows[] = [
				'role' => $role,
				'accountId' => $configured[$role] ?? $this->suggest($spaceId, $code),
				'configured' => isset($configured[$role]),
				'suggestedCode' => $code,
			];
		}
		return ['companyId' => $companyId, 'accounts' => $rows];
	}

	/**
	 * Set the account of some roles; the others are kept.
	 *
	 * @param array<string, mixed> $accounts account id per role
	 * @return LibreFinanceBrAccountingPostingAccounts
	 * @throws DomainException profile_not_found, invalid_posting_role, invalid_account
	 */
	public function saveAccounts(int $spaceId, int $companyId, string $cnpj, array $accounts, string $uid): array {
		$this->profiles->requireConfigurable($spaceId, $companyId, $cnpj);
		$roles = BrazilianChart::taxRoles();
		if ($accounts === [] || count($accounts) > count($roles)) {
			throw new DomainException('invalid_posting_role');
		}
		foreach ($accounts as $role => $accountId) {
			if (!is_string($role) || !isset($roles[$role])) {
				throw new DomainException('invalid_posting_role');
			}
			if (!is_int($accountId) || $accountId <= 0) {
				throw new DomainException('invalid_account');
			}
		}
		$now = $this->time->getTime();
		$this->db->beginTransaction();
		try {
			foreach ($accounts as $role => $accountId) {
				$this->saveAccount($spaceId, $companyId, (string)$role, (int)$accountId, $uid, $now);
			}
			$this->db->commit();
		} catch (\Throwable $e) {
			$this->db->rollBack();
			throw $e;
		}
		return $this->accounts($spaceId, $companyId);
	}

	/**
	 * What posting the period would make now, and what is posted.
	 *
	 * @return LibreFinanceBrAccountingCbsPostingPreview
	 * @throws DomainException invalid_month, profile_not_found
	 */
	public function preview(int $spaceId, int $companyId, string $period): array {
		$this->finance->requireModule($spaceId, Application::APP_ID);
		CbsMonthlyPosting::period($period);
		$profile = $this->profiles->row($spaceId, $companyId) ?? throw new DomainException('profile_not_found');
		$plan = $this->plan($spaceId, $companyId, $profile, $period);
		$current = $this->current($spaceId, $companyId, self::KIND_CBS_MONTH, $period, null);
		return [
			'period' => $period,
			'blocker' => $plan['blocker'],
			'appropriated' => $plan['totals']['appropriated'],
			'used' => $plan['totals']['used'],
			'journals' => $plan['journals'],
			'posted' => $current === null ? null : self::view($current),
			'upToDate' => $current !== null && $plan['hash'] !== null && (string)$current['payload_hash'] === $plan['hash'],
		];
	}

	/**
	 * Post the period's journals in the core ledger (manager), replacing a
	 * previous posting of other data.
	 *
	 * @return LibreFinanceBrAccountingPosting
	 * @throws DomainException invalid_month, profile_not_found, postings_need_production,
	 *         period_not_posted, posting_accounts_missing, nothing_to_post, and the core's
	 *         (permission_denied, fiscal_period_closed, account_not_found, idempotency_conflict, ...)
	 */
	public function post(int $spaceId, int $companyId, string $cnpj, string $period, string $uid): array {
		CbsMonthlyPosting::period($period);
		$profile = $this->profiles->requireConfigurable($spaceId, $companyId, $cnpj);
		$plan = $this->plan($spaceId, $companyId, $profile, $period);
		if ($plan['blocker'] !== null) {
			throw new DomainException($plan['blocker']);
		}
		$current = $this->current($spaceId, $companyId, self::KIND_CBS_MONTH, $period, null);
		$amount = $plan['totals']['appropriated'] + $plan['totals']['used'];
		return self::view($this->replace($spaceId, $companyId, self::KIND_CBS_MONTH, $period, null, $current,
			$plan['journals'], $amount, $uid));
	}

	/**
	 * Post the CBS and IBS of every NFS-e the company issued with competence
	 * in the period, and reverse the posting of each one cancelled or replaced
	 * since (manager). Converges: running it again changes only what changed.
	 *
	 * @return LibreFinanceBrAccountingDocumentSync
	 * @throws DomainException invalid_month, profile_not_found, postings_need_production,
	 *         period_not_posted, posting_accounts_missing, the source's and the core's
	 */
	public function syncDocuments(int $spaceId, int $companyId, string $cnpj, string $period, string $uid): array {
		CbsMonthlyPosting::period($period);
		$profile = $this->profiles->requireConfigurable($spaceId, $companyId, $cnpj);
		if ((string)$profile['environment'] !== 'production') {
			throw new DomainException('postings_need_production');
		}
		$start = $this->start->period();
		if (!CbsMonthlyPosting::postable($period, $start)) {
			throw new DomainException('period_not_posted');
		}
		$accounts = $this->configured($spaceId, $companyId);
		$documents = $this->documents->documents($spaceId, FiscalDocumentReader::NFSE_SOURCE,
			$period . '-01', CbsMonthlyPosting::lastDay($period));
		$result = ['period' => $period, 'documents' => count($documents), 'posted' => 0, 'reversed' => 0, 'unchanged' => 0];
		$seen = [];
		foreach ($documents as $document) {
			$key = (string)($document['key'] ?? '');
			if ($key === '' || isset($seen[$key])) {
				continue;
			}
			$seen[$key] = true;
			$journal = DocumentPosting::journal($document, (string)$profile['cnpj'], $accounts, $start);
			$current = $this->current($spaceId, $companyId, self::KIND_NFSE, $period, $key);
			if ($journal === null) {
				if ($current !== null) {
					$this->voidPosting($spaceId, $current, 'NFS-e cancelada ou substituída');
					$result['reversed']++;
				}
				continue;
			}
			if ($current !== null && (string)$current['payload_hash'] === CbsMonthlyPosting::hash([$journal])) {
				$result['unchanged']++;
				continue;
			}
			$amount = $journal['lines'][0]['debitMinor'] ?? 0;
			$this->replace($spaceId, $companyId, self::KIND_NFSE, $period, $key, $current, [$journal], $amount, $uid);
			$result['posted']++;
		}
		// A document of the period the source no longer returns (moved to another competence) is reversed too.
		foreach ($this->openDocumentPostings($spaceId, $companyId, $period) as $row) {
			if (!isset($seen[(string)$row['document_key']])) {
				$this->voidPosting($spaceId, $row, 'NFS-e fora da competência');
				$result['reversed']++;
			}
		}
		return $result;
	}

	/** @return LibreFinanceBrAccountingPostingList */
	public function list(int $spaceId, int $companyId): array {
		$this->finance->requireModule($spaceId, Application::APP_ID);
		$q = $this->db->getQueryBuilder();
		$q->select('*')->from(self::POSTINGS)
			->where($q->expr()->eq('space_id', $q->createNamedParameter($spaceId, IQueryBuilder::PARAM_INT)))
			->andWhere($q->expr()->eq('company_id', $q->createNamedParameter($companyId, IQueryBuilder::PARAM_INT)))
			->orderBy('id', 'DESC')->setMaxResults(self::LIST_LIMIT);
		return ['postings' => array_map(self::view(...), $q->executeQuery()->fetchAllAssociative())];
	}

	/**
	 * @param array<string, mixed> $profile
	 * @return array{blocker: ?string, totals: array{appropriated: int, used: int}, journals: list<array<string, mixed>>, hash: ?string}
	 */
	private function plan(int $spaceId, int $companyId, array $profile, string $period): array {
		$totals = CbsMonthlyPosting::totals($this->credits($spaceId, $companyId, $period));
		$blocked = static fn (string $code): array => ['blocker' => $code, 'totals' => $totals, 'journals' => [], 'hash' => null];
		if ((string)$profile['environment'] !== 'production') {
			return $blocked('postings_need_production');
		}
		if (!CbsMonthlyPosting::postable($period, $this->start->period())) {
			return $blocked('period_not_posted');
		}
		$accounts = $this->configured($spaceId, $companyId);
		try {
			$journals = CbsMonthlyPosting::journals($period, $totals, $accounts);
		} catch (DomainException $e) {
			return $blocked($e->getMessage());
		}
		if ($journals === []) {
			return $blocked('nothing_to_post');
		}
		return ['blocker' => null, 'totals' => $totals, 'journals' => $journals, 'hash' => CbsMonthlyPosting::hash($journals)];
	}

	/** @return list<array<string, mixed>> credit lines of the production files for the period */
	private function credits(int $spaceId, int $companyId, string $period): array {
		$q = $this->db->getQueryBuilder();
		$q->select('data')->from(CbsAssessmentService::ITEMS)
			->where($q->expr()->eq('space_id', $q->createNamedParameter($spaceId, IQueryBuilder::PARAM_INT)))
			->andWhere($q->expr()->eq('company_id', $q->createNamedParameter($companyId, IQueryBuilder::PARAM_INT)))
			->andWhere($q->expr()->eq('environment', $q->createNamedParameter('production')))
			->andWhere($q->expr()->eq('kind', $q->createNamedParameter('creditos')))
			->andWhere($q->expr()->eq('period', $q->createNamedParameter($period)))
			->orderBy('id', 'ASC');
		$lines = [];
		foreach ($q->executeQuery()->fetchFirstColumn() as $json) {
			try {
				$line = json_decode((string)$json, true, 32, JSON_THROW_ON_ERROR);
			} catch (\JsonException) {
				continue;
			}
			if (is_array($line)) {
				$lines[] = $line;
			}
		}
		return $lines;
	}

	/** @return array<string, int> */
	private function configured(int $spaceId, int $companyId): array {
		$q = $this->db->getQueryBuilder();
		$q->select('role', 'account_id')->from(self::ACCOUNTS)
			->where($q->expr()->eq('space_id', $q->createNamedParameter($spaceId, IQueryBuilder::PARAM_INT)))
			->andWhere($q->expr()->eq('company_id', $q->createNamedParameter($companyId, IQueryBuilder::PARAM_INT)));
		$out = [];
		foreach ($q->executeQuery()->fetchAllAssociative() as $row) {
			$out[(string)$row['role']] = (int)$row['account_id'];
		}
		return $out;
	}

	private function suggest(int $spaceId, string $code): ?int {
		try {
			return $this->finance->accountIdByCode($spaceId, Application::APP_ID, $code);
		} catch (DomainException) {
			return null;
		}
	}

	private function saveAccount(int $spaceId, int $companyId, string $role, int $accountId, string $uid, int $now): void {
		$q = $this->db->getQueryBuilder();
		$updated = $q->update(self::ACCOUNTS)
			->set('account_id', $q->createNamedParameter($accountId, IQueryBuilder::PARAM_INT))
			->set('updated_by', $q->createNamedParameter($uid))
			->set('updated_at', $q->createNamedParameter($now, IQueryBuilder::PARAM_INT))
			->where($q->expr()->eq('space_id', $q->createNamedParameter($spaceId, IQueryBuilder::PARAM_INT)))
			->andWhere($q->expr()->eq('company_id', $q->createNamedParameter($companyId, IQueryBuilder::PARAM_INT)))
			->andWhere($q->expr()->eq('role', $q->createNamedParameter($role)))
			->executeStatement();
		if ($updated > 0) {
			return;
		}
		$q = $this->db->getQueryBuilder();
		$q->insert(self::ACCOUNTS)->values([
			'space_id' => $q->createNamedParameter($spaceId, IQueryBuilder::PARAM_INT),
			'company_id' => $q->createNamedParameter($companyId, IQueryBuilder::PARAM_INT),
			'role' => $q->createNamedParameter($role),
			'account_id' => $q->createNamedParameter($accountId, IQueryBuilder::PARAM_INT),
			'updated_by' => $q->createNamedParameter($uid),
			'updated_at' => $q->createNamedParameter($now, IQueryBuilder::PARAM_INT),
		])->executeStatement();
	}

	/**
	 * Post the journals unless the posting in force has the same data; a
	 * posting of other data is reversed first.
	 *
	 * @param array<string, mixed>|null $current
	 * @param list<array<string, mixed>> $journals
	 * @return array<string, mixed> the posting row in force
	 */
	private function replace(int $spaceId, int $companyId, string $kind, string $period, ?string $documentKey,
		?array $current, array $journals, int $amount, string $uid): array {
		$hash = CbsMonthlyPosting::hash($journals);
		if ($current !== null && (string)$current['payload_hash'] === $hash) {
			return $current;
		}
		if ($current !== null) {
			$this->voidPosting($spaceId, $current, 'Substituído pelos dados atuais');
		}
		// The sequence keeps a key from coming back after its journals were voided
		// (the same data posted again after a correction posts anew).
		$subject = $documentKey === null ? $period : substr(hash('sha256', $documentKey), 0, 24);
		$key = ($kind === self::KIND_NFSE ? 'nfse-' : 'cbs-month-') . $companyId . '-' . $subject . '-'
			. ($this->postings($spaceId, $companyId, $kind, $period, $documentKey) + 1) . '-' . substr($hash, 0, 12);
		$this->finance->postModuleJournals($spaceId, Application::APP_ID, $key, $journals);
		return $this->insertPosting($spaceId, $companyId, $kind, $period, $documentKey, $key, $hash, $amount, count($journals), $uid);
	}

	/** @param array<string, mixed> $row */
	private function voidPosting(int $spaceId, array $row, string $reason): void {
		$this->finance->voidModuleJournals($spaceId, Application::APP_ID, (string)$row['idem_key'], $reason);
		$q = $this->db->getQueryBuilder();
		$q->update(self::POSTINGS)
			->set('status', $q->createNamedParameter('voided'))
			->set('voided_at', $q->createNamedParameter($this->time->getTime(), IQueryBuilder::PARAM_INT))
			->where($q->expr()->eq('id', $q->createNamedParameter((int)$row['id'], IQueryBuilder::PARAM_INT)))
			->executeStatement();
	}

	private function scope(IQueryBuilder $q, int $spaceId, int $companyId, string $kind, string $period, ?string $documentKey): void {
		$q->from(self::POSTINGS)
			->where($q->expr()->eq('space_id', $q->createNamedParameter($spaceId, IQueryBuilder::PARAM_INT)))
			->andWhere($q->expr()->eq('company_id', $q->createNamedParameter($companyId, IQueryBuilder::PARAM_INT)))
			->andWhere($q->expr()->eq('kind', $q->createNamedParameter($kind)))
			->andWhere($q->expr()->eq('period', $q->createNamedParameter($period)));
		if ($documentKey !== null) {
			$q->andWhere($q->expr()->eq('document_key', $q->createNamedParameter($documentKey)));
		}
	}

	/** @return array<string, mixed>|null the posting in force for the period, or for the document */
	private function current(int $spaceId, int $companyId, string $kind, string $period, ?string $documentKey): ?array {
		$q = $this->db->getQueryBuilder();
		$q->select('*');
		$this->scope($q, $spaceId, $companyId, $kind, $period, $documentKey);
		$q->andWhere($q->expr()->eq('status', $q->createNamedParameter('posted')))
			->orderBy('id', 'DESC')->setMaxResults(1);
		$row = $q->executeQuery()->fetchAssociative();
		return $row === false ? null : $row;
	}

	/** @return list<array<string, mixed>> document postings in force for the period */
	private function openDocumentPostings(int $spaceId, int $companyId, string $period): array {
		$q = $this->db->getQueryBuilder();
		$q->select('*');
		$this->scope($q, $spaceId, $companyId, self::KIND_NFSE, $period, null);
		$q->andWhere($q->expr()->eq('status', $q->createNamedParameter('posted')))->orderBy('id', 'ASC');
		return $q->executeQuery()->fetchAllAssociative();
	}

	private function postings(int $spaceId, int $companyId, string $kind, string $period, ?string $documentKey): int {
		$q = $this->db->getQueryBuilder();
		$q->select($q->func()->count('*'));
		$this->scope($q, $spaceId, $companyId, $kind, $period, $documentKey);
		return (int)$q->executeQuery()->fetchOne();
	}

	/** @return array<string, mixed> */
	private function insertPosting(int $spaceId, int $companyId, string $kind, string $period, ?string $documentKey,
		string $key, string $hash, int $amount, int $journals, string $uid): array {
		$q = $this->db->getQueryBuilder();
		try {
			$q->insert(self::POSTINGS)->values([
				'space_id' => $q->createNamedParameter($spaceId, IQueryBuilder::PARAM_INT),
				'company_id' => $q->createNamedParameter($companyId, IQueryBuilder::PARAM_INT),
				'kind' => $q->createNamedParameter($kind),
				'period' => $q->createNamedParameter($period),
				'document_key' => $q->createNamedParameter($documentKey, $documentKey === null ? IQueryBuilder::PARAM_NULL : IQueryBuilder::PARAM_STR),
				'idem_key' => $q->createNamedParameter($key),
				'payload_hash' => $q->createNamedParameter($hash),
				'amount' => $q->createNamedParameter($amount, IQueryBuilder::PARAM_INT),
				'journals' => $q->createNamedParameter($journals, IQueryBuilder::PARAM_INT),
				'status' => $q->createNamedParameter('posted'),
				'posted_by' => $q->createNamedParameter($uid),
				'posted_at' => $q->createNamedParameter($this->time->getTime(), IQueryBuilder::PARAM_INT),
			])->executeStatement();
		} catch (DbException $e) {
			// A concurrent post of the same data recorded the key first: the core replayed it.
			if ($e->getReason() !== DbException::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
				throw $e;
			}
		}
		$q = $this->db->getQueryBuilder();
		$q->select('*')->from(self::POSTINGS)
			->where($q->expr()->eq('space_id', $q->createNamedParameter($spaceId, IQueryBuilder::PARAM_INT)))
			->andWhere($q->expr()->eq('company_id', $q->createNamedParameter($companyId, IQueryBuilder::PARAM_INT)))
			->andWhere($q->expr()->eq('idem_key', $q->createNamedParameter($key)));
		$row = $q->executeQuery()->fetchAssociative();
		return $row === false ? throw new DomainException('concurrent_change') : $row;
	}

	/**
	 * @param array<string, mixed> $row
	 * @return LibreFinanceBrAccountingPosting
	 */
	private static function view(array $row): array {
		return [
			'id' => (int)$row['id'],
			'kind' => (string)$row['kind'] === self::KIND_NFSE ? self::KIND_NFSE : self::KIND_CBS_MONTH,
			'period' => (string)$row['period'],
			'documentKey' => $row['document_key'] === null ? null : (string)$row['document_key'],
			'amount' => (int)$row['amount'],
			'journals' => (int)$row['journals'],
			'status' => (string)$row['status'] === 'voided' ? 'voided' : 'posted',
			'postedBy' => (string)$row['posted_by'],
			'postedAt' => (int)$row['posted_at'],
			'voidedAt' => $row['voided_at'] === null ? null : (int)$row['voided_at'],
		];
	}
}
