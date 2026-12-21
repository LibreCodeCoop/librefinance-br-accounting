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
use OCA\LibreFinanceBrAccounting\ResponseDefinitions;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\Exception as DbException;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Postings of the CBS assessment in the core ledger (mixed model): the
 * monthly journals of the appropriated and used credits, from the files of
 * the production environment only, from FIRST_PERIOD on. The ledger accounts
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
 */
final class PostingService {
	public const ACCOUNTS = 'lfba_posting_accounts';
	public const POSTINGS = 'lfba_postings';
	public const KIND_CBS_MONTH = 'cbs_month';
	private const LIST_LIMIT = 50;

	public function __construct(
		private IDBConnection $db,
		private FinanceApi $finance,
		private ProfileService $profiles,
		private ITimeFactory $time,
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
		$current = $this->current($spaceId, $companyId, $period);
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
		$hash = (string)$plan['hash'];
		$current = $this->current($spaceId, $companyId, $period);
		if ($current !== null && (string)$current['payload_hash'] === $hash) {
			return self::view($current);
		}
		if ($current !== null) {
			$this->finance->voidModuleJournals($spaceId, Application::APP_ID, (string)$current['idem_key'],
				'Substituído pelos dados atuais da apuração assistida');
			$this->setVoided((int)$current['id']);
		}
		// The sequence keeps a key from coming back after its journals were voided
		// (the same data posted again after a correction posts anew).
		$key = 'cbs-month-' . $companyId . '-' . $period . '-' . ($this->postings($spaceId, $companyId, $period) + 1)
			. '-' . substr($hash, 0, 12);
		$this->finance->postModuleJournals($spaceId, Application::APP_ID, $key, $plan['journals']);
		$row = $this->insertPosting($spaceId, $companyId, $period, $key, $hash, $plan['totals'], count($plan['journals']), $uid);
		return self::view($row);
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
		if (!CbsMonthlyPosting::postable($period)) {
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

	/** @return array<string, mixed>|null the posting in force for the period */
	private function current(int $spaceId, int $companyId, string $period): ?array {
		$q = $this->db->getQueryBuilder();
		$q->select('*')->from(self::POSTINGS)
			->where($q->expr()->eq('space_id', $q->createNamedParameter($spaceId, IQueryBuilder::PARAM_INT)))
			->andWhere($q->expr()->eq('company_id', $q->createNamedParameter($companyId, IQueryBuilder::PARAM_INT)))
			->andWhere($q->expr()->eq('kind', $q->createNamedParameter(self::KIND_CBS_MONTH)))
			->andWhere($q->expr()->eq('period', $q->createNamedParameter($period)))
			->andWhere($q->expr()->eq('status', $q->createNamedParameter('posted')))
			->orderBy('id', 'DESC')->setMaxResults(1);
		$row = $q->executeQuery()->fetchAssociative();
		return $row === false ? null : $row;
	}

	private function postings(int $spaceId, int $companyId, string $period): int {
		$q = $this->db->getQueryBuilder();
		$q->select($q->func()->count('*'))->from(self::POSTINGS)
			->where($q->expr()->eq('space_id', $q->createNamedParameter($spaceId, IQueryBuilder::PARAM_INT)))
			->andWhere($q->expr()->eq('company_id', $q->createNamedParameter($companyId, IQueryBuilder::PARAM_INT)))
			->andWhere($q->expr()->eq('kind', $q->createNamedParameter(self::KIND_CBS_MONTH)))
			->andWhere($q->expr()->eq('period', $q->createNamedParameter($period)));
		return (int)$q->executeQuery()->fetchOne();
	}

	private function setVoided(int $id): void {
		$q = $this->db->getQueryBuilder();
		$q->update(self::POSTINGS)
			->set('status', $q->createNamedParameter('voided'))
			->set('voided_at', $q->createNamedParameter($this->time->getTime(), IQueryBuilder::PARAM_INT))
			->where($q->expr()->eq('id', $q->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
			->executeStatement();
	}

	/**
	 * @param array{appropriated: int, used: int} $totals
	 * @return array<string, mixed>
	 */
	private function insertPosting(int $spaceId, int $companyId, string $period, string $key, string $hash,
		array $totals, int $journals, string $uid): array {
		$q = $this->db->getQueryBuilder();
		try {
			$q->insert(self::POSTINGS)->values([
				'space_id' => $q->createNamedParameter($spaceId, IQueryBuilder::PARAM_INT),
				'company_id' => $q->createNamedParameter($companyId, IQueryBuilder::PARAM_INT),
				'kind' => $q->createNamedParameter(self::KIND_CBS_MONTH),
				'period' => $q->createNamedParameter($period),
				'idem_key' => $q->createNamedParameter($key),
				'payload_hash' => $q->createNamedParameter($hash),
				'amount' => $q->createNamedParameter($totals['appropriated'] + $totals['used'], IQueryBuilder::PARAM_INT),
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
			'kind' => 'cbs_month',
			'period' => (string)$row['period'],
			'amount' => (int)$row['amount'],
			'journals' => (int)$row['journals'],
			'status' => (string)$row['status'] === 'voided' ? 'voided' : 'posted',
			'postedBy' => (string)$row['posted_by'],
			'postedAt' => (int)$row['posted_at'],
			'voidedAt' => $row['voided_at'] === null ? null : (int)$row['voided_at'],
		];
	}
}
