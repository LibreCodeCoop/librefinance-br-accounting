<?php
/**
 * SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\LibreFinanceBrAccounting\Service;

use DateTimeZone;
use DomainException;
use OCA\LibreFinance\PublicAPI\FinanceApi;
use OCA\LibreFinanceBrAccounting\AppInfo\Application;
use OCA\LibreFinanceBrAccounting\Domain\MeiRevenue;
use OCA\LibreFinanceBrAccounting\ResponseDefinitions;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\Exception as DbException;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Gross revenue of an MEI per month (lfba_mei_revenue) and its yearly
 * summary: the two totals the annual declaration (DASN-SIMEI) asks for and
 * where they stand against the limit. The amounts are typed by the user: an
 * MEI may sell to a consumer without a fiscal document. The issued NFS-e of
 * each month are shown beside them, to compare, when the NFS-e module is on.
 *
 * Reading needs reports.read; recording needs workspace.configure and the
 * company's CNPJ.
 *
 * @psalm-import-type LibreFinanceBrAccountingMeiMonth from ResponseDefinitions
 * @psalm-import-type LibreFinanceBrAccountingMeiYear from ResponseDefinitions
 */
final class MeiRevenueService {
	public const TABLE = 'lfba_mei_revenue';
	private const MAX_AMOUNT = 100_000_000_000;

	public function __construct(
		private IDBConnection $db,
		private FinanceApi $finance,
		private ProfileService $profiles,
		private FiscalDocumentReader $documents,
		private ITimeFactory $time,
	) {
	}

	/**
	 * @return LibreFinanceBrAccountingMeiYear
	 * @throws DomainException profile_not_found, mei_profile_required, mei_year_unsupported, mei_before_opening
	 */
	public function year(int $spaceId, int $companyId, int $year): array {
		$this->finance->requireModuleCapability($spaceId, Application::APP_ID, 'reports.read');
		$profile = $this->profiles->row($spaceId, $companyId);
		if ($profile === null) {
			throw new DomainException('profile_not_found');
		}
		$openedOn = self::openedOn($profile);
		$cargo = (bool)(int)$profile['mei_cargo'];
		$limit = MeiRevenue::limit($year, $openedOn, $cargo);
		$rows = $this->rows($spaceId, $companyId, $year);
		$issued = $this->issued($spaceId, (string)$profile['cnpj'], $year);
		$months = [];
		$products = 0;
		$services = 0;
		for ($number = 13 - $limit['months']; $number <= 12; $number++) {
			$period = sprintf('%04d-%02d', $year, $number);
			$row = $rows[$period] ?? null;
			$months[] = [
				'period' => $period,
				'products' => (int)($row['products'] ?? 0),
				'services' => (int)($row['services'] ?? 0),
				'recorded' => $row !== null,
				'issuedServices' => $issued === null ? null : ($issued[$period] ?? 0),
			];
			$products += (int)($row['products'] ?? 0);
			$services += (int)($row['services'] ?? 0);
		}
		return [
			'companyId' => $companyId,
			'year' => $year,
			'openedOn' => $openedOn,
			'cargo' => $cargo,
			'months' => $months,
			'products' => $products,
			'services' => $services,
			'total' => $products + $services,
			'limit' => $limit['limit'],
			'annualLimit' => $limit['annual'],
			'limitMonths' => $limit['months'],
			'limitSource' => $limit['source'],
			'level' => MeiRevenue::level($products + $services, $limit['limit']),
		];
	}

	/**
	 * Records (or corrects) the revenue of a month and returns the year.
	 *
	 * @return LibreFinanceBrAccountingMeiYear
	 * @throws DomainException see ProfileService::requireConfigurable; mei_profile_required, invalid_month,
	 *         mei_before_opening, mei_year_unsupported, mei_future_month, invalid_revenue, concurrent_change
	 */
	public function record(int $spaceId, int $companyId, string $cnpj, string $period, int $products, int $services,
		string $uid): array {
		$profile = $this->profiles->requireConfigurable($spaceId, $companyId, $cnpj);
		MeiRevenue::requirePeriod($period, self::openedOn($profile));
		$today = $this->time->getDateTime()->setTimezone(new DateTimeZone('America/Sao_Paulo'));
		if ($period > $today->format('Y-m')) {
			throw new DomainException('mei_future_month');
		}
		if ($products < 0 || $services < 0 || $products > self::MAX_AMOUNT || $services > self::MAX_AMOUNT) {
			throw new DomainException('invalid_revenue');
		}
		$values = [
			'products' => [$products, IQueryBuilder::PARAM_INT],
			'services' => [$services, IQueryBuilder::PARAM_INT],
			'updated_by' => [$uid, IQueryBuilder::PARAM_STR],
			'updated_at' => [$this->time->getTime(), IQueryBuilder::PARAM_INT],
		];
		$keys = [
			'space_id' => [$spaceId, IQueryBuilder::PARAM_INT],
			'company_id' => [$companyId, IQueryBuilder::PARAM_INT],
			'period' => [$period, IQueryBuilder::PARAM_STR],
		];
		$update = $this->db->getQueryBuilder();
		$update->update(self::TABLE);
		foreach ($values as $column => [$value, $type]) {
			$update->set($column, $update->createNamedParameter($value, $type));
		}
		foreach ($keys as $column => [$value, $type]) {
			$update->andWhere($update->expr()->eq($column, $update->createNamedParameter($value, $type)));
		}
		if ($update->executeStatement() === 0) {
			$insert = $this->db->getQueryBuilder();
			$insert->insert(self::TABLE);
			foreach ($keys + $values as $column => [$value, $type]) {
				$insert->setValue($column, $insert->createNamedParameter($value, $type));
			}
			try {
				$insert->executeStatement();
			} catch (DbException $e) {
				if ($e->getReason() === DbException::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
					throw new DomainException('concurrent_change', previous: $e);
				}
				throw $e;
			}
		}
		return $this->year($spaceId, $companyId, (int)substr($period, 0, 4));
	}

	/**
	 * @param array<string, mixed> $profile
	 * @throws DomainException mei_profile_required
	 */
	private static function openedOn(array $profile): string {
		if ((string)$profile['tax_regime'] !== 'mei' || $profile['mei_opened_on'] === null) {
			throw new DomainException('mei_profile_required');
		}
		return (string)$profile['mei_opened_on'];
	}

	/** @return array<string, array<string, mixed>> by period */
	private function rows(int $spaceId, int $companyId, int $year): array {
		$q = $this->db->getQueryBuilder();
		$q->select('period', 'products', 'services')->from(self::TABLE)
			->where($q->expr()->eq('space_id', $q->createNamedParameter($spaceId, IQueryBuilder::PARAM_INT)))
			->andWhere($q->expr()->eq('company_id', $q->createNamedParameter($companyId, IQueryBuilder::PARAM_INT)))
			->andWhere($q->expr()->gte('period', $q->createNamedParameter($year . '-01')))
			->andWhere($q->expr()->lte('period', $q->createNamedParameter($year . '-12')));
		return array_column($q->executeQuery()->fetchAllAssociative(), null, 'period');
	}

	/**
	 * Authorized NFS-e the company issued, per month; null when they cannot be
	 * read (the comparison is a help, so it never blocks the summary).
	 *
	 * @return array<string, int>|null
	 */
	private function issued(int $spaceId, string $cnpj, int $year): ?array {
		try {
			$documents = $this->documents->documents($spaceId, FiscalDocumentReader::NFSE_SOURCE, $year . '-01-01', $year . '-12-31');
		} catch (DomainException) {
			return null;
		}
		$totals = [];
		foreach ($documents as $document) {
			if ($document['direction'] === 'outbound' && $document['status'] === 'authorized'
				&& $document['issuerTaxId'] === $cnpj && $document['currency'] === 'BRL') {
				$period = substr((string)$document['competence'], 0, 7);
				$totals[$period] = ($totals[$period] ?? 0) + (int)$document['totalMinor'];
			}
		}
		return $totals;
	}
}
