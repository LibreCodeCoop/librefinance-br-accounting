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
use OCA\LibreFinanceBrAccounting\Domain\GovernmentCredential;
use OCA\LibreFinanceBrAccounting\ResponseDefinitions;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\Exception as DbException;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\Security\ICredentialsManager;

/**
 * Government API credentials of a company (lfba_credentials). The client
 * secret is kept only in the Nextcloud credentials manager (encrypted with
 * the instance secret), together with the client id it was saved for, and is
 * never returned or logged: the API answers only whether one is set. Every
 * call needs workspace.configure; writes also need the company's CNPJ and its
 * fiscal profile.
 *
 * @psalm-import-type LibreFinanceBrAccountingCredential from ResponseDefinitions
 * @psalm-import-type LibreFinanceBrAccountingCredentialList from ResponseDefinitions
 */
final class CredentialService {
	public const TABLE = 'lfba_credentials';

	public function __construct(
		private IDBConnection $db,
		private FinanceApi $finance,
		private ICredentialsManager $credentials,
		private ProfileService $profiles,
		private ITimeFactory $time,
	) {
	}

	/** @return LibreFinanceBrAccountingCredentialList */
	public function list(int $spaceId, int $companyId): array {
		$this->finance->requireModuleCapability($spaceId, Application::APP_ID, 'workspace.configure');
		$q = $this->db->getQueryBuilder();
		$q->select('*')->from(self::TABLE)
			->where($q->expr()->eq('space_id', $q->createNamedParameter($spaceId, IQueryBuilder::PARAM_INT)))
			->andWhere($q->expr()->eq('company_id', $q->createNamedParameter($companyId, IQueryBuilder::PARAM_INT)))
			->orderBy('kind', 'ASC')->addOrderBy('environment', 'ASC');
		return ['credentials' => array_map(fn (array $row): array => $this->view($row),
			$q->executeQuery()->fetchAllAssociative())];
	}

	/**
	 * Save a credential. A null secret keeps the stored one, which is allowed
	 * only while the client id stays the same.
	 *
	 * @return LibreFinanceBrAccountingCredential
	 * @throws DomainException invalid_credential_kind, invalid_environment, invalid_client_id,
	 *         invalid_client_secret, client_secret_required, profile_not_found, concurrent_change
	 */
	public function save(int $spaceId, int $companyId, string $cnpj, string $kind, string $environment,
		string $clientId, #[\SensitiveParameter] ?string $secret, string $uid): array {
		$this->requireCompany($spaceId, $companyId, $cnpj);
		$kind = GovernmentCredential::kind($kind);
		$environment = GovernmentCredential::environment($environment);
		$clientId = GovernmentCredential::clientId($clientId);
		if ($secret !== null) {
			$secret = GovernmentCredential::clientSecret($secret);
		}
		$row = $this->row($spaceId, $companyId, $kind, $environment);
		$stored = $this->stored($spaceId, $companyId, $kind, $environment);
		if (GovernmentCredential::secretRequired($stored['clientId'] ?? null, $stored !== null, $clientId, $secret)) {
			throw new DomainException('client_secret_required');
		}
		$now = $this->time->getTime();
		$this->db->beginTransaction();
		try {
			if ($row === null) {
				$q = $this->db->getQueryBuilder();
				$q->insert(self::TABLE)->values([
					'space_id' => $q->createNamedParameter($spaceId, IQueryBuilder::PARAM_INT),
					'company_id' => $q->createNamedParameter($companyId, IQueryBuilder::PARAM_INT),
					'kind' => $q->createNamedParameter($kind),
					'environment' => $q->createNamedParameter($environment),
					'client_id' => $q->createNamedParameter($clientId),
					'updated_by' => $q->createNamedParameter($uid),
					'updated_at' => $q->createNamedParameter($now, IQueryBuilder::PARAM_INT),
				])->executeStatement();
			} else {
				$q = $this->db->getQueryBuilder();
				$q->update(self::TABLE)
					->set('client_id', $q->createNamedParameter($clientId))
					->set('updated_by', $q->createNamedParameter($uid))
					->set('updated_at', $q->createNamedParameter($now, IQueryBuilder::PARAM_INT));
				$this->whereKey($q, $spaceId, $companyId, $kind, $environment);
				$q->executeStatement();
			}
			if ($secret !== null) {
				$this->credentials->store('', self::credentialId($spaceId, $companyId, $kind, $environment),
					['clientId' => $clientId, 'secret' => $secret]);
			}
			$this->db->commit();
		} catch (DbException $e) {
			$this->db->rollBack();
			if ($e->getReason() === DbException::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
				throw new DomainException('concurrent_change', previous: $e);
			}
			throw $e;
		} catch (\Throwable $e) {
			$this->db->rollBack();
			throw $e;
		}
		$saved = $this->row($spaceId, $companyId, $kind, $environment);
		if ($saved === null) {
			throw new DomainException('concurrent_change');
		}
		return $this->view($saved);
	}

	/**
	 * Remove a credential and its secret.
	 *
	 * @return array{deleted: bool}
	 * @throws DomainException invalid_credential_kind, invalid_environment, profile_not_found
	 */
	public function delete(int $spaceId, int $companyId, string $cnpj, string $kind, string $environment): array {
		$this->requireCompany($spaceId, $companyId, $cnpj);
		$kind = GovernmentCredential::kind($kind);
		$environment = GovernmentCredential::environment($environment);
		$q = $this->db->getQueryBuilder();
		$q->delete(self::TABLE);
		$this->whereKey($q, $spaceId, $companyId, $kind, $environment);
		$deleted = $q->executeStatement() > 0;
		$this->credentials->delete('', self::credentialId($spaceId, $companyId, $kind, $environment));
		return ['deleted' => $deleted];
	}

	/**
	 * Client id and secret for a government call, for the services of this
	 * app only (never for a response). The caller has passed the workspace
	 * checks and the production opt-in.
	 *
	 * @return array{clientId: string, secret: string}
	 * @throws DomainException credential_not_configured
	 */
	public function secret(int $spaceId, int $companyId, string $kind, string $environment): array {
		$row = $this->row($spaceId, $companyId, $kind, $environment);
		$stored = $this->stored($spaceId, $companyId, $kind, $environment);
		if ($row === null || $stored === null || $stored['clientId'] !== (string)$row['client_id']) {
			throw new DomainException('credential_not_configured');
		}
		return $stored;
	}

	public static function credentialId(int $spaceId, int $companyId, string $kind, string $environment): string {
		return Application::APP_ID . '/credential/' . $spaceId . '/' . $companyId . '/' . $kind . '/' . $environment;
	}

	private function requireCompany(int $spaceId, int $companyId, string $cnpj): void {
		$this->finance->requireModuleCapability($spaceId, Application::APP_ID, 'workspace.configure');
		$this->finance->requireCompanyCnpj($spaceId, Application::APP_ID, $companyId, $cnpj);
		$profile = $this->profiles->row($spaceId, $companyId);
		if ($profile === null || (string)$profile['cnpj'] !== $cnpj) {
			throw new DomainException('profile_not_found');
		}
	}

	/** @return array{clientId: string, secret: string}|null */
	private function stored(int $spaceId, int $companyId, string $kind, string $environment): ?array {
		$value = $this->credentials->retrieve('', self::credentialId($spaceId, $companyId, $kind, $environment));
		if (!is_array($value) || !is_string($value['clientId'] ?? null) || !is_string($value['secret'] ?? null)
			|| $value['secret'] === '') {
			return null;
		}
		return ['clientId' => $value['clientId'], 'secret' => $value['secret']];
	}

	/** @return array<string, mixed>|null */
	private function row(int $spaceId, int $companyId, string $kind, string $environment): ?array {
		$q = $this->db->getQueryBuilder();
		$q->select('*')->from(self::TABLE);
		$this->whereKey($q, $spaceId, $companyId, $kind, $environment);
		$row = $q->executeQuery()->fetchAssociative();
		return $row === false ? null : $row;
	}

	private function whereKey(IQueryBuilder $q, int $spaceId, int $companyId, string $kind, string $environment): void {
		$q->where($q->expr()->eq('space_id', $q->createNamedParameter($spaceId, IQueryBuilder::PARAM_INT)))
			->andWhere($q->expr()->eq('company_id', $q->createNamedParameter($companyId, IQueryBuilder::PARAM_INT)))
			->andWhere($q->expr()->eq('kind', $q->createNamedParameter($kind)))
			->andWhere($q->expr()->eq('environment', $q->createNamedParameter($environment)));
	}

	/**
	 * @param array<string, mixed> $row
	 * @return LibreFinanceBrAccountingCredential
	 */
	private function view(array $row): array {
		$kind = (string)$row['kind'] === 'cgibs' ? 'cgibs' : 'rfb_integra';
		$environment = (string)$row['environment'] === 'production' ? 'production' : 'restricted';
		$stored = $this->stored((int)$row['space_id'], (int)$row['company_id'], $kind, $environment);
		return [
			'kind' => $kind,
			'environment' => $environment,
			'clientId' => (string)$row['client_id'],
			'secretSet' => $stored !== null && $stored['clientId'] === (string)$row['client_id'],
			'updatedBy' => (string)$row['updated_by'],
			'updatedAt' => (int)$row['updated_at'],
		];
	}
}
