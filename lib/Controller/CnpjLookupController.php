<?php
/**
 * SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\LibreFinanceBrAccounting\Controller;

use OCA\LibreFinanceBrAccounting\ResponseDefinitions;
use OCA\LibreFinanceBrAccounting\Service\CnpjLookupService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\OpenAPI;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * @psalm-import-type LibreFinanceBrAccountingError from ResponseDefinitions
 * @psalm-import-type LibreFinanceBrAccountingCnpjLookup from ResponseDefinitions
 * @psalm-import-type LibreFinanceBrAccountingCnpjService from ResponseDefinitions
 */
final class CnpjLookupController extends ApiController {
	public function __construct(
		string $appName,
		IRequest $request,
		IUserSession $session,
		private CnpjLookupService $lookup,
	) {
		parent::__construct($appName, $request, $session);
	}

	/**
	 * Tell whether the administrator enabled the CNPJ lookup, and which service receives the CNPJ
	 *
	 * @param int $spaceId Workspace identifier
	 * @return JSONResponse<Http::STATUS_OK, LibreFinanceBrAccountingCnpjService, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND|Http::STATUS_UNPROCESSABLE_ENTITY, LibreFinanceBrAccountingError, array{}>
	 *
	 * 200: State of the lookup; nothing is sent to the service
	 * 401: Authentication required
	 * 403: Module disabled for the workspace or the caller
	 * 404: Workspace or module not found
	 * 422: Invalid request
	 */
	#[OpenAPI(scope: OpenAPI::SCOPE_DEFAULT)]
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/spaces/{spaceId}/cnpj-lookup')]
	public function index(int $spaceId): JSONResponse {
		return $this->respond(fn (): array => $this->lookup->service($spaceId));
	}

	/**
	 * Look up the public data of one CNPJ; the answer is not stored
	 *
	 * @param int $spaceId Workspace identifier
	 * @param string $cnpj CNPJ, numeric or alphanumeric, with or without punctuation
	 * @return JSONResponse<Http::STATUS_OK, LibreFinanceBrAccountingCnpjLookup, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND|Http::STATUS_UNPROCESSABLE_ENTITY|Http::STATUS_TOO_MANY_REQUESTS|Http::STATUS_BAD_GATEWAY, LibreFinanceBrAccountingError, array{}>
	 *
	 * 200: Public data of the CNPJ, with its source and dates
	 * 401: Authentication required
	 * 403: Permission to manage contacts required or module disabled
	 * 404: Workspace or module not found, or CNPJ not known by the service
	 * 422: Lookup disabled or invalid CNPJ
	 * 429: Limit of the service or of this app reached
	 * 502: The service did not answer or its answer could not be read
	 */
	#[OpenAPI(scope: OpenAPI::SCOPE_DEFAULT)]
	#[NoAdminRequired]
	#[UserRateLimit(limit: 20, period: 60)]
	#[FrontpageRoute(verb: 'POST', url: '/api/spaces/{spaceId}/cnpj-lookup')]
	public function lookup(int $spaceId, string $cnpj): JSONResponse {
		return $this->respond(fn (): array => $this->lookup->lookup($spaceId, $cnpj));
	}
}
