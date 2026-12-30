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
use OCA\LibreFinanceBrAccounting\Domain\CnpjRecord;
use OCA\LibreFinanceBrAccounting\Domain\TaxId;
use OCA\LibreFinanceBrAccounting\Http\HttpTransport;
use OCA\LibreFinanceBrAccounting\Http\TransportException;
use OCA\LibreFinanceBrAccounting\ResponseDefinitions;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;

/**
 * Looks up one CNPJ in the public data service the administrator chose. Off
 * while the app setting `cnpj_lookup_url` is empty (the default). The server
 * sends only the CNPJ, only when a person asks, and keeps nothing: the answer
 * goes to the screen, where the person decides what to save in the core.
 *
 * @psalm-import-type LibreFinanceBrAccountingCnpjLookup from ResponseDefinitions
 * @psalm-import-type LibreFinanceBrAccountingCnpjService from ResponseDefinitions
 */
final class CnpjLookupService {
	public const KEY = 'cnpj_lookup_url';
	/** Seconds. The person is waiting and can always type the data instead. */
	private const TIMEOUT = 8;
	private const DATE_TIMEOUT = 3;

	public function __construct(
		private FinanceApi $finance,
		private IAppConfig $config,
		private HttpTransport $http,
		private ITimeFactory $time,
	) {
	}

	/** @return LibreFinanceBrAccountingCnpjService */
	public function service(int $spaceId): array {
		$this->finance->requireModule($spaceId, Application::APP_ID);
		$url = self::validUrl($this->config->getValueString(Application::APP_ID, self::KEY, ''));
		return ['enabled' => $url !== null, 'service' => $url === null ? null : (string)parse_url($url, PHP_URL_HOST)];
	}

	/**
	 * @return LibreFinanceBrAccountingCnpjLookup
	 * @throws DomainException cnpj_lookup_disabled, invalid_cnpj, cnpj_not_found, cnpj_lookup_limited,
	 *         cnpj_lookup_unavailable, cnpj_lookup_invalid
	 */
	public function lookup(int $spaceId, string $cnpj): array {
		// Only who can register a company or a contact has a use for it.
		$this->finance->requireModuleCapability($spaceId, Application::APP_ID, 'contacts.manage');
		$url = self::validUrl($this->config->getValueString(Application::APP_ID, self::KEY, ''));
		if ($url === null) {
			throw new DomainException('cnpj_lookup_disabled');
		}
		$cnpj = (string)TaxId::normalize($cnpj);
		// A CPF is never sent.
		if (!TaxId::isCnpj($cnpj)) {
			throw new DomainException('invalid_cnpj');
		}
		$record = CnpjRecord::fromAnswer($this->get($url . $cnpj, self::TIMEOUT), $cnpj);
		$contacts = $this->finance->contactsByTaxIds($spaceId, Application::APP_ID, [$cnpj])['contacts'];
		return [
			...$record,
			'service' => (string)parse_url($url, PHP_URL_HOST),
			'lookedUpAt' => $this->time->getTime(),
			'dataDate' => $this->dataDate($url),
			'contacts' => array_map(static fn (array $contact): array => ['id' => (int)$contact['id'],
				'name' => (string)$contact['name']], $contacts),
		];
	}

	/** HTTPS address ending in "/", without credentials, query or fragment; null when unset or invalid. */
	public static function validUrl(string $url): ?string {
		$parts = parse_url(trim($url));
		if (!is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || ($parts['host'] ?? '') === ''
			|| array_diff(array_keys($parts), ['scheme', 'host', 'port', 'path']) !== []) {
			return null;
		}
		return rtrim(trim($url), '/') . '/';
	}

	private function get(string $url, int $timeout): string {
		try {
			$answer = $this->http->get($url, ['Accept' => 'application/json'], $timeout);
		} catch (TransportException) {
			throw new DomainException('cnpj_lookup_unavailable');
		}
		return match ($answer->status) {
			200 => $answer->body,
			404 => throw new DomainException('cnpj_not_found'),
			429 => throw new DomainException('cnpj_lookup_limited'),
			default => throw new DomainException('cnpj_lookup_unavailable'),
		};
	}

	/** Month (YYYY-MM) or day the Receita extracted the data; null when the service does not say. */
	private function dataDate(string $url): ?string {
		try {
			$answer = json_decode($this->get($url . 'updated', self::DATE_TIMEOUT), true);
		} catch (DomainException) {
			return null;
		}
		$date = is_array($answer) ? ($answer['message'] ?? null) : null;
		return is_string($date) && preg_match('/^[0-9]{4}-(0[1-9]|1[0-2])(-[0-9]{2})?$/D', $date) === 1 ? $date : null;
	}
}
