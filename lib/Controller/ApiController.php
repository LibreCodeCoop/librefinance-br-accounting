<?php
/**
 * SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\LibreFinanceBrAccounting\Controller;

use DomainException;
use OCA\LibreFinanceBrAccounting\Service\InvalidRowsException;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;

/** Maps the domain error codes of the services to HTTP statuses. */
abstract class ApiController extends Controller {
	public function __construct(
		string $appName,
		IRequest $request,
		private IUserSession $session,
	) {
		parent::__construct($appName, $request);
	}

	/**
	 * @param callable(string): array<string, mixed> $work receives the user id
	 */
	protected function respond(callable $work): JSONResponse {
		$uid = $this->session->getUser()?->getUID();
		if ($uid === null) {
			return new JSONResponse(['error' => 'authentication_required'], Http::STATUS_UNAUTHORIZED);
		}
		try {
			return new JSONResponse($work($uid), Http::STATUS_OK);
		} catch (InvalidRowsException $e) {
			return new JSONResponse(['error' => 'invalid_rows', 'errors' => $e->rows], Http::STATUS_UNPROCESSABLE_ENTITY);
		} catch (DomainException $e) {
			$code = $e->getMessage();
			return new JSONResponse(['error' => $code], self::status($code));
		}
	}

	public static function status(string $code): int {
		return match ($code) {
			'authentication_required' => Http::STATUS_UNAUTHORIZED,
			'permission_denied', 'module_disabled' => Http::STATUS_FORBIDDEN,
			'space_not_found', 'module_not_found', 'company_not_found', 'profile_not_found',
			'associate_not_found', 'cbs_request_not_found', 'darf_not_found', 'cnpj_not_found' => Http::STATUS_NOT_FOUND,
			'concurrent_change', 'associate_exists', 'cbs_request_open', 'darf_request_open', 'idempotency_conflict' => Http::STATUS_CONFLICT,
			'cbs_daily_limit', 'rfb_rate_limited', 'cnpj_lookup_limited' => Http::STATUS_TOO_MANY_REQUESTS,
			'rfb_unavailable', 'rfb_unauthorized', 'rfb_invalid_request',
			'rfb_invalid_response', 'rfb_not_found', 'rfb_file_unavailable', 'fiscal_source_unavailable',
			'cnpj_lookup_unavailable', 'cnpj_lookup_invalid' => Http::STATUS_BAD_GATEWAY,
			default => Http::STATUS_UNPROCESSABLE_ENTITY,
		};
	}
}
