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
use OCA\LibreFinanceBrAccounting\Domain\FiscalProfile;
use OCA\LibreFinanceBrAccounting\ResponseDefinitions;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\Exception as DbException;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IConfig;
use OCP\IDBConnection;

/**
 * Fiscal profile of each company of a workspace (lfba_profiles). Reading
 * needs the module enabled for the caller; saving needs workspace.configure
 * and a company of the workspace whose CNPJ matches (FinanceApi).
 *
 * @psalm-import-type LibreFinanceBrAccountingProfile from ResponseDefinitions
 * @psalm-import-type LibreFinanceBrAccountingProfileList from ResponseDefinitions
 */
final class ProfileService {
	public const TABLE = 'lfba_profiles';

	public function __construct(
		private IDBConnection $db,
		private FinanceApi $finance,
		private IConfig $config,
		private ITimeFactory $time,
	) {
	}

	/** @return LibreFinanceBrAccountingProfileList */
	public function list(int $spaceId): array {
		$this->finance->requireModule($spaceId, Application::APP_ID);
		$q = $this->db->getQueryBuilder();
		$q->select('*')->from(self::TABLE)
			->where($q->expr()->eq('space_id', $q->createNamedParameter($spaceId, IQueryBuilder::PARAM_INT)))
			->orderBy('company_id', 'ASC');
		return [
			'profiles' => array_map(self::view(...), $q->executeQuery()->fetchAllAssociative()),
			'productionAvailable' => $this->productionAllowed(),
		];
	}

	/**
	 * @return LibreFinanceBrAccountingProfile
	 * @throws DomainException see FiscalProfile::normalize and FinanceApi::requireCompanyCnpj; concurrent_change
	 */
	public function save(int $spaceId, int $companyId, string $cnpj, string $taxRegime, bool $cooperative,
		?int $cooperativeRegimeYear, string $environment, string $uid, ?string $meiOpenedOn = null,
		bool $meiCargo = false): array {
		$this->finance->requireModuleCapability($spaceId, Application::APP_ID, 'workspace.configure');
		$this->finance->requireCompanyCnpj($spaceId, Application::APP_ID, $companyId, $cnpj);
		$profile = FiscalProfile::normalize($taxRegime, $cooperative, $cooperativeRegimeYear, $environment,
			$this->productionAllowed(), $meiOpenedOn, $meiCargo);
		$values = [
			'cnpj' => [$cnpj, IQueryBuilder::PARAM_STR],
			'tax_regime' => [$profile['taxRegime'], IQueryBuilder::PARAM_STR],
			'cooperative' => [$profile['cooperative'] ? 1 : 0, IQueryBuilder::PARAM_INT],
			'cooperative_regime_year' => [$profile['cooperativeRegimeYear'],
				$profile['cooperativeRegimeYear'] === null ? IQueryBuilder::PARAM_NULL : IQueryBuilder::PARAM_INT],
			'environment' => [$profile['environment'], IQueryBuilder::PARAM_STR],
			'mei_opened_on' => [$profile['meiOpenedOn'],
				$profile['meiOpenedOn'] === null ? IQueryBuilder::PARAM_NULL : IQueryBuilder::PARAM_STR],
			'mei_cargo' => [$profile['meiCargo'] ? 1 : 0, IQueryBuilder::PARAM_INT],
			'updated_by' => [$uid, IQueryBuilder::PARAM_STR],
			'updated_at' => [$this->time->getTime(), IQueryBuilder::PARAM_INT],
		];
		try {
			$update = $this->db->getQueryBuilder();
			$update->update(self::TABLE);
			foreach ($values as $column => [$value, $type]) {
				$update->set($column, $update->createNamedParameter($value, $type));
			}
			$update->where($update->expr()->eq('space_id', $update->createNamedParameter($spaceId, IQueryBuilder::PARAM_INT)))
				->andWhere($update->expr()->eq('company_id', $update->createNamedParameter($companyId, IQueryBuilder::PARAM_INT)));
			if ($update->executeStatement() === 0) {
				$insert = $this->db->getQueryBuilder();
				$insert->insert(self::TABLE)
					->setValue('space_id', $insert->createNamedParameter($spaceId, IQueryBuilder::PARAM_INT))
					->setValue('company_id', $insert->createNamedParameter($companyId, IQueryBuilder::PARAM_INT));
				foreach ($values as $column => [$value, $type]) {
					$insert->setValue($column, $insert->createNamedParameter($value, $type));
				}
				$insert->executeStatement();
			}
		} catch (DbException $e) {
			if ($e->getReason() === DbException::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
				throw new DomainException('concurrent_change', previous: $e);
			}
			throw $e;
		}
		$row = $this->row($spaceId, $companyId);
		if ($row === null) {
			throw new DomainException('concurrent_change');
		}
		return self::view($row);
	}

	/**
	 * The stored profile of a company, for the other services of this app
	 * (the caller has already passed the workspace checks).
	 *
	 * @return array<string, mixed>|null
	 */
	public function row(int $spaceId, int $companyId): ?array {
		$q = $this->db->getQueryBuilder();
		$q->select('*')->from(self::TABLE)
			->where($q->expr()->eq('space_id', $q->createNamedParameter($spaceId, IQueryBuilder::PARAM_INT)))
			->andWhere($q->expr()->eq('company_id', $q->createNamedParameter($companyId, IQueryBuilder::PARAM_INT)));
		$row = $q->executeQuery()->fetchAssociative();
		return $row === false ? null : $row;
	}

	/**
	 * Checks for a change to a company's data in this app: workspace.configure,
	 * the company's CNPJ and its stored fiscal profile, which it returns.
	 *
	 * @return array<string, mixed>
	 * @throws DomainException see FinanceApi; profile_not_found
	 */
	public function requireConfigurable(int $spaceId, int $companyId, string $cnpj): array {
		$this->finance->requireModuleCapability($spaceId, Application::APP_ID, 'workspace.configure');
		$this->finance->requireCompanyCnpj($spaceId, Application::APP_ID, $companyId, $cnpj);
		$profile = $this->row($spaceId, $companyId);
		if ($profile === null || (string)$profile['cnpj'] !== $cnpj) {
			throw new DomainException('profile_not_found');
		}
		return $profile;
	}

	public function productionAllowed(): bool {
		return $this->config->getSystemValue(Application::PRODUCTION_CONFIG_KEY, false) === true;
	}

	/**
	 * @param array<string, mixed> $row
	 * @return LibreFinanceBrAccountingProfile
	 */
	private static function view(array $row): array {
		$regime = (string)$row['tax_regime'];
		return [
			'companyId' => (int)$row['company_id'],
			'cnpj' => (string)$row['cnpj'],
			'taxRegime' => match ($regime) {
				'mei' => 'mei',
				'lucro_presumido' => 'lucro_presumido',
				'lucro_real' => 'lucro_real',
				default => 'simples_nacional',
			},
			'cooperative' => (bool)(int)$row['cooperative'],
			'cooperativeRegimeYear' => $row['cooperative_regime_year'] === null ? null : (int)$row['cooperative_regime_year'],
			'environment' => (string)$row['environment'] === 'production' ? 'production' : 'restricted',
			'meiOpenedOn' => $row['mei_opened_on'] === null ? null : (string)$row['mei_opened_on'],
			'meiCargo' => (bool)(int)$row['mei_cargo'],
			'updatedBy' => (string)$row['updated_by'],
			'updatedAt' => (int)$row['updated_at'],
		];
	}
}
