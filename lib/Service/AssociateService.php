<?php
/**
 * SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\LibreFinanceBrAccounting\Service;

use DomainException;
use OCA\LibreFinanceBrAccounting\Domain\AssociatesFile;
use OCA\LibreFinanceBrAccounting\Domain\BusinessDays;
use OCA\LibreFinanceBrAccounting\Domain\TaxId;
use OCA\LibreFinanceBrAccounting\ResponseDefinitions;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\Exception as DbException;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Associates of a cooperative company (lfba_associates) with an append-only
 * change log (lfba_associate_log), and the associates file of the option for
 * the specific regime of IBS and CBS. Associates hold personal data (CPF):
 * every call needs workspace.configure, the company's CNPJ and a fiscal
 * profile marked as cooperative.
 *
 * @psalm-import-type LibreFinanceBrAccountingAssociate from ResponseDefinitions
 * @psalm-import-type LibreFinanceBrAccountingAssociateList from ResponseDefinitions
 * @psalm-import-type LibreFinanceBrAccountingAssociateLog from ResponseDefinitions
 * @psalm-import-type LibreFinanceBrAccountingAssociatesFile from ResponseDefinitions
 */
final class AssociateService {
	public const TABLE = 'lfba_associates';
	public const LOG = 'lfba_associate_log';
	public const MAX_IMPORT = 1000;

	public function __construct(
		private IDBConnection $db,
		private ProfileService $profiles,
		private ITimeFactory $time,
	) {
	}

	/** @return LibreFinanceBrAccountingAssociateList */
	public function list(int $spaceId, int $companyId, string $cnpj): array {
		$this->requireCooperative($spaceId, $companyId, $cnpj);
		return ['associates' => array_map(self::view(...), $this->rows($spaceId, $companyId))];
	}

	/**
	 * @return LibreFinanceBrAccountingAssociate
	 * @throws DomainException invalid_tax_id, invalid_name, invalid_date, invalid_dates, associate_exists
	 */
	public function create(int $spaceId, int $companyId, string $cnpj, string $taxId, string $name,
		?string $admittedOn, ?string $leftOn, string $uid): array {
		$this->requireCooperative($spaceId, $companyId, $cnpj);
		$values = self::values($taxId, $name, $admittedOn, $leftOn);
		$this->db->beginTransaction();
		try {
			$id = $this->insert($spaceId, $companyId, $values, $uid);
			$this->db->commit();
		} catch (\Throwable $e) {
			$this->db->rollBack();
			throw self::conflict($e);
		}
		return self::view($this->row($spaceId, $companyId, $id) ?? throw new DomainException('associate_not_found'));
	}

	/**
	 * Add many associates at once: every row is checked first and nothing is
	 * saved when any row is refused.
	 *
	 * @param list<mixed> $rows each {taxId, name, admittedOn?, leftOn?}
	 * @return array{created: int}
	 * @throws InvalidRowsException with the refused rows; DomainException too_many_rows
	 */
	public function import(int $spaceId, int $companyId, string $cnpj, array $rows, string $uid): array {
		$this->requireCooperative($spaceId, $companyId, $cnpj);
		if ($rows === [] || count($rows) > self::MAX_IMPORT) {
			throw new DomainException('too_many_rows');
		}
		$existing = array_flip(array_column($this->rows($spaceId, $companyId), 'tax_id'));
		$values = [];
		$errors = [];
		foreach (array_values($rows) as $index => $row) {
			try {
				if (!is_array($row)) {
					throw new DomainException('invalid_row');
				}
				$value = self::values(self::text($row['taxId'] ?? null), self::text($row['name'] ?? null),
					self::optional($row['admittedOn'] ?? null), self::optional($row['leftOn'] ?? null));
				if (isset($existing[$value['tax_id']])) {
					throw new DomainException('associate_exists');
				}
				$existing[$value['tax_id']] = true;
				$values[] = $value;
			} catch (DomainException $e) {
				$errors[] = ['row' => $index + 1, 'error' => $e->getMessage()];
			}
		}
		if ($errors !== []) {
			throw new InvalidRowsException($errors);
		}
		$this->db->beginTransaction();
		try {
			foreach ($values as $value) {
				$this->insert($spaceId, $companyId, $value, $uid);
			}
			$this->db->commit();
		} catch (\Throwable $e) {
			$this->db->rollBack();
			throw self::conflict($e);
		}
		return ['created' => count($values)];
	}

	/**
	 * @return LibreFinanceBrAccountingAssociate
	 * @throws DomainException associate_not_found, invalid_tax_id, invalid_name, invalid_date, invalid_dates, associate_exists
	 */
	public function update(int $spaceId, int $companyId, string $cnpj, int $id, string $taxId, string $name,
		?string $admittedOn, ?string $leftOn, string $uid): array {
		$this->requireCooperative($spaceId, $companyId, $cnpj);
		$values = self::values($taxId, $name, $admittedOn, $leftOn);
		$this->db->beginTransaction();
		try {
			$before = $this->row($spaceId, $companyId, $id) ?? throw new DomainException('associate_not_found');
			$q = $this->db->getQueryBuilder();
			$q->update(self::TABLE)
				->set('tax_id', $q->createNamedParameter($values['tax_id']))
				->set('name', $q->createNamedParameter($values['name']))
				->set('admitted_on', $q->createNamedParameter($values['admitted_on'],
					$values['admitted_on'] === null ? IQueryBuilder::PARAM_NULL : IQueryBuilder::PARAM_STR))
				->set('left_on', $q->createNamedParameter($values['left_on'],
					$values['left_on'] === null ? IQueryBuilder::PARAM_NULL : IQueryBuilder::PARAM_STR))
				->set('updated_by', $q->createNamedParameter($uid))
				->set('updated_at', $q->createNamedParameter($this->time->getTime(), IQueryBuilder::PARAM_INT))
				->where($q->expr()->eq('id', $q->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
			$q->executeStatement();
			$this->log($spaceId, $companyId, $id, 'updated', self::state($before), $values, $uid);
			$this->db->commit();
		} catch (\Throwable $e) {
			$this->db->rollBack();
			throw self::conflict($e);
		}
		return self::view($this->row($spaceId, $companyId, $id) ?? throw new DomainException('associate_not_found'));
	}

	/**
	 * @return array{deleted: bool}
	 */
	public function delete(int $spaceId, int $companyId, string $cnpj, int $id, string $uid): array {
		$this->requireCooperative($spaceId, $companyId, $cnpj);
		$this->db->beginTransaction();
		try {
			$before = $this->row($spaceId, $companyId, $id);
			if ($before !== null) {
				$q = $this->db->getQueryBuilder();
				$q->delete(self::TABLE)->where($q->expr()->eq('id', $q->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
				$q->executeStatement();
				$this->log($spaceId, $companyId, $id, 'deleted', self::state($before), null, $uid);
			}
			$this->db->commit();
		} catch (\Throwable $e) {
			$this->db->rollBack();
			throw $e;
		}
		return ['deleted' => $before !== null];
	}

	/** @return LibreFinanceBrAccountingAssociateLog */
	public function history(int $spaceId, int $companyId, string $cnpj): array {
		$this->requireCooperative($spaceId, $companyId, $cnpj);
		$q = $this->db->getQueryBuilder();
		$q->select('*')->from(self::LOG)
			->where($q->expr()->eq('space_id', $q->createNamedParameter($spaceId, IQueryBuilder::PARAM_INT)))
			->andWhere($q->expr()->eq('company_id', $q->createNamedParameter($companyId, IQueryBuilder::PARAM_INT)))
			->orderBy('id', 'DESC')->setMaxResults(200);
		return ['entries' => array_map(static fn (array $r): array => [
			'associateId' => (int)$r['associate_id'],
			'action' => match ((string)$r['action']) {
				'updated' => 'updated',
				'deleted' => 'deleted',
				default => 'created',
			},
			'before' => self::decode($r['before_state']),
			'after' => self::decode($r['after_state']),
			'actor' => (string)$r['actor'],
			'at' => (int)$r['created_at'],
		], $q->executeQuery()->fetchAllAssociative())];
	}

	/**
	 * The associates file for the associates on the reference date, or the
	 * problems that block it.
	 *
	 * @return LibreFinanceBrAccountingAssociatesFile
	 * @throws DomainException invalid_date
	 */
	public function file(int $spaceId, int $companyId, string $cnpj, string $date): array {
		$this->requireCooperative($spaceId, $companyId, $cnpj);
		self::date($date);
		$associates = array_map(static fn (array $r): array => [
			'id' => (int)$r['id'],
			'taxId' => (string)$r['tax_id'],
			'admittedOn' => $r['admitted_on'] === null ? null : (string)$r['admitted_on'],
			'leftOn' => $r['left_on'] === null ? null : (string)$r['left_on'],
		], $this->rows($spaceId, $companyId));
		$problems = AssociatesFile::problems($associates, $date);
		if ($problems !== []) {
			return ['date' => $date, 'fileName' => null, 'content' => null, 'count' => 0, 'problems' => $problems];
		}
		$file = AssociatesFile::build($associates, $date);
		return ['date' => $date, 'fileName' => 'associados-' . $cnpj . '-' . str_replace('-', '', $date) . '.txt',
			'content' => $file['content'], 'count' => $file['count'], 'problems' => []];
	}

	private function requireCooperative(int $spaceId, int $companyId, string $cnpj): void {
		$profile = $this->profiles->requireConfigurable($spaceId, $companyId, $cnpj);
		if (!(bool)(int)$profile['cooperative']) {
			throw new DomainException('not_cooperative');
		}
	}

	/** @param array{tax_id: string, name: string, admitted_on: ?string, left_on: ?string} $values */
	private function insert(int $spaceId, int $companyId, array $values, string $uid): int {
		$q = $this->db->getQueryBuilder();
		$q->insert(self::TABLE)->values([
			'space_id' => $q->createNamedParameter($spaceId, IQueryBuilder::PARAM_INT),
			'company_id' => $q->createNamedParameter($companyId, IQueryBuilder::PARAM_INT),
			'tax_id' => $q->createNamedParameter($values['tax_id']),
			'name' => $q->createNamedParameter($values['name']),
			'admitted_on' => $q->createNamedParameter($values['admitted_on'],
				$values['admitted_on'] === null ? IQueryBuilder::PARAM_NULL : IQueryBuilder::PARAM_STR),
			'left_on' => $q->createNamedParameter($values['left_on'],
				$values['left_on'] === null ? IQueryBuilder::PARAM_NULL : IQueryBuilder::PARAM_STR),
			'updated_by' => $q->createNamedParameter($uid),
			'updated_at' => $q->createNamedParameter($this->time->getTime(), IQueryBuilder::PARAM_INT),
		])->executeStatement();
		$id = $q->getLastInsertId();
		$this->log($spaceId, $companyId, $id, 'created', null, $values, $uid);
		return $id;
	}

	/**
	 * @param array<string, ?string>|null $before
	 * @param array<string, ?string>|null $after
	 */
	private function log(int $spaceId, int $companyId, int $associateId, string $action, ?array $before, ?array $after,
		string $uid): void {
		$q = $this->db->getQueryBuilder();
		$q->insert(self::LOG)->values([
			'space_id' => $q->createNamedParameter($spaceId, IQueryBuilder::PARAM_INT),
			'company_id' => $q->createNamedParameter($companyId, IQueryBuilder::PARAM_INT),
			'associate_id' => $q->createNamedParameter($associateId, IQueryBuilder::PARAM_INT),
			'action' => $q->createNamedParameter($action),
			'before_state' => $q->createNamedParameter($before === null ? null : json_encode($before, JSON_THROW_ON_ERROR),
				$before === null ? IQueryBuilder::PARAM_NULL : IQueryBuilder::PARAM_STR),
			'after_state' => $q->createNamedParameter($after === null ? null : json_encode($after, JSON_THROW_ON_ERROR),
				$after === null ? IQueryBuilder::PARAM_NULL : IQueryBuilder::PARAM_STR),
			'actor' => $q->createNamedParameter($uid),
			'created_at' => $q->createNamedParameter($this->time->getTime(), IQueryBuilder::PARAM_INT),
		])->executeStatement();
	}

	/**
	 * @return array{tax_id: string, name: string, admitted_on: ?string, left_on: ?string}
	 * @throws DomainException invalid_tax_id, invalid_name, invalid_date, invalid_dates
	 */
	private static function values(string $taxId, string $name, ?string $admittedOn, ?string $leftOn): array {
		$normalized = TaxId::normalize($taxId) ?? throw new DomainException('invalid_tax_id');
		$name = trim($name);
		if ($name === '' || mb_strlen($name) > 190 || preg_match('/[\x00-\x1F\x7F]/', $name) === 1) {
			throw new DomainException('invalid_name');
		}
		$admittedOn = $admittedOn === null || $admittedOn === '' ? null : self::date($admittedOn);
		$leftOn = $leftOn === null || $leftOn === '' ? null : self::date($leftOn);
		if ($leftOn !== null && ($admittedOn === null || $leftOn < $admittedOn)) {
			throw new DomainException('invalid_dates');
		}
		return ['tax_id' => $normalized, 'name' => $name, 'admitted_on' => $admittedOn, 'left_on' => $leftOn];
	}

	private static function date(string $value): string {
		try {
			return BusinessDays::date($value)->format('Y-m-d');
		} catch (\InvalidArgumentException) {
			throw new DomainException('invalid_date');
		}
	}

	private static function text(mixed $value): string {
		return is_string($value) ? $value : throw new DomainException('invalid_row');
	}

	private static function optional(mixed $value): ?string {
		return $value === null || is_string($value) ? $value : throw new DomainException('invalid_row');
	}

	private static function conflict(\Throwable $e): \Throwable {
		return $e instanceof DbException && $e->getReason() === DbException::REASON_UNIQUE_CONSTRAINT_VIOLATION
			? new DomainException('associate_exists', previous: $e) : $e;
	}

	/** @return array<string, ?string>|null */
	private static function decode(mixed $value): ?array {
		if (!is_string($value) || $value === '') {
			return null;
		}
		$decoded = json_decode($value, true);
		return is_array($decoded) ? $decoded : null;
	}

	/**
	 * @param array<string, mixed> $row
	 * @return array{tax_id: string, name: string, admitted_on: ?string, left_on: ?string}
	 */
	private static function state(array $row): array {
		return ['tax_id' => (string)$row['tax_id'], 'name' => (string)$row['name'],
			'admitted_on' => $row['admitted_on'] === null ? null : (string)$row['admitted_on'],
			'left_on' => $row['left_on'] === null ? null : (string)$row['left_on']];
	}

	/** @return list<array<string, mixed>> */
	private function rows(int $spaceId, int $companyId): array {
		$q = $this->db->getQueryBuilder();
		$q->select('*')->from(self::TABLE)
			->where($q->expr()->eq('space_id', $q->createNamedParameter($spaceId, IQueryBuilder::PARAM_INT)))
			->andWhere($q->expr()->eq('company_id', $q->createNamedParameter($companyId, IQueryBuilder::PARAM_INT)))
			->orderBy('name', 'ASC')->addOrderBy('id', 'ASC');
		return $q->executeQuery()->fetchAllAssociative();
	}

	/** @return array<string, mixed>|null */
	private function row(int $spaceId, int $companyId, int $id): ?array {
		$q = $this->db->getQueryBuilder();
		$q->select('*')->from(self::TABLE)
			->where($q->expr()->eq('id', $q->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
			->andWhere($q->expr()->eq('space_id', $q->createNamedParameter($spaceId, IQueryBuilder::PARAM_INT)))
			->andWhere($q->expr()->eq('company_id', $q->createNamedParameter($companyId, IQueryBuilder::PARAM_INT)));
		$row = $q->executeQuery()->fetchAssociative();
		return $row === false ? null : $row;
	}

	/**
	 * @param array<string, mixed> $row
	 * @return LibreFinanceBrAccountingAssociate
	 */
	private static function view(array $row): array {
		return [
			'id' => (int)$row['id'],
			'taxId' => (string)$row['tax_id'],
			'name' => (string)$row['name'],
			'admittedOn' => $row['admitted_on'] === null ? null : (string)$row['admitted_on'],
			'leftOn' => $row['left_on'] === null ? null : (string)$row['left_on'],
			'updatedBy' => (string)$row['updated_by'],
			'updatedAt' => (int)$row['updated_at'],
		];
	}
}
