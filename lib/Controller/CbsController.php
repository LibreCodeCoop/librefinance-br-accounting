<?php
/**
 * SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\LibreFinanceBrAccounting\Controller;

use OCA\LibreFinanceBrAccounting\ResponseDefinitions;
use OCA\LibreFinanceBrAccounting\Service\CbsAssessmentService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\OpenAPI;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * CBS assisted assessment of a company: requests to the Receita Federal,
 * their status, and the balances per assessment period received so far.
 *
 * @psalm-import-type LibreFinanceBrAccountingError from ResponseDefinitions
 * @psalm-import-type LibreFinanceBrAccountingCbsRequest from ResponseDefinitions
 * @psalm-import-type LibreFinanceBrAccountingCbsRequestList from ResponseDefinitions
 * @psalm-import-type LibreFinanceBrAccountingCbsSummary from ResponseDefinitions
 * @psalm-import-type LibreFinanceBrAccountingCbsItemList from ResponseDefinitions
 */
final class CbsController extends ApiController {
	public function __construct(
		string $appName,
		IRequest $request,
		IUserSession $session,
		private CbsAssessmentService $cbs,
	) {
		parent::__construct($appName, $request, $session);
	}

	/**
	 * CBS balances of a company per assessment period
	 *
	 * @param int $spaceId Workspace identifier
	 * @param int $companyId Company identifier in the workspace
	 * @return JSONResponse<Http::STATUS_OK, LibreFinanceBrAccountingCbsSummary, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND, LibreFinanceBrAccountingError, array{}>
	 *
	 * 200: Totals in cents per period (YYYY-MM), newest first, from the files received so far
	 * 401: Authentication required
	 * 403: Module disabled for the workspace or the caller
	 * 404: Workspace, module or fiscal profile not found
	 */
	#[OpenAPI(scope: OpenAPI::SCOPE_DEFAULT)]
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/spaces/{spaceId}/companies/{companyId}/cbs/summary')]
	public function summary(int $spaceId, int $companyId): JSONResponse {
		return $this->respond(fn (): array => $this->cbs->summary($spaceId, $companyId));
	}

	/**
	 * Debits, credits or payments of one CBS assessment period
	 *
	 * @param int $spaceId Workspace identifier
	 * @param int $companyId Company identifier in the workspace
	 * @param string $kind debitos, creditos, pagamentos or recolhimentos
	 * @param string $period Assessment period (YYYY-MM)
	 * @return JSONResponse<Http::STATUS_OK, LibreFinanceBrAccountingCbsItemList, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND|Http::STATUS_UNPROCESSABLE_ENTITY, LibreFinanceBrAccountingError, array{}>
	 *
	 * 200: At most 1000 items, with the line as the Receita sent it
	 * 401: Authentication required
	 * 403: Module disabled for the workspace or the caller
	 * 404: Workspace, module or fiscal profile not found
	 * 422: Invalid kind or period
	 */
	#[OpenAPI(scope: OpenAPI::SCOPE_DEFAULT)]
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/spaces/{spaceId}/companies/{companyId}/cbs/items')]
	public function items(int $spaceId, int $companyId, string $kind, string $period): JSONResponse {
		return $this->respond(fn (): array => $this->cbs->items($spaceId, $companyId, $kind, $period));
	}

	/**
	 * Recent requests of a company to the CBS assisted assessment
	 *
	 * @param int $spaceId Workspace identifier
	 * @param int $companyId Company identifier in the workspace
	 * @return JSONResponse<Http::STATUS_OK, LibreFinanceBrAccountingCbsRequestList, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND, LibreFinanceBrAccountingError, array{}>
	 *
	 * 200: The 50 newest requests
	 * 401: Authentication required
	 * 403: Module disabled for the workspace or the caller
	 * 404: Workspace or module not found
	 */
	#[OpenAPI(scope: OpenAPI::SCOPE_DEFAULT)]
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/spaces/{spaceId}/companies/{companyId}/cbs/requests')]
	public function requests(int $spaceId, int $companyId): JSONResponse {
		return $this->respond(fn (): array => $this->cbs->list($spaceId, $companyId));
	}

	/**
	 * Ask the Receita Federal for the CBS debits, credits or payments of a company
	 *
	 * Sends one request to the government API with the company's Receita
	 * Integra credential, in the environment of its fiscal profile. The file
	 * is read later, when the request is completed.
	 *
	 * @param int $spaceId Workspace identifier
	 * @param int $companyId Company identifier in the workspace
	 * @param string $cnpj CNPJ of the company, 14 characters
	 * @param string $kind debitos, creditos, pagamentos or recolhimentos
	 * @return JSONResponse<Http::STATUS_OK, LibreFinanceBrAccountingCbsRequest, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND|Http::STATUS_CONFLICT|Http::STATUS_UNPROCESSABLE_ENTITY|Http::STATUS_TOO_MANY_REQUESTS|Http::STATUS_BAD_GATEWAY, LibreFinanceBrAccountingError, array{}>
	 *
	 * 200: Request accepted by the Receita, with its status
	 * 401: Authentication required
	 * 403: Workspace configuration permission required or module disabled
	 * 404: Workspace, module, company or fiscal profile not found
	 * 409: A request of this kind is still open
	 * 422: Invalid kind, missing credential, production not allowed, or CNPJ that is not the company's
	 * 429: The 4 daily requests of this kind were used, or the Receita refused for its limit
	 * 502: The Receita refused or did not answer
	 */
	#[OpenAPI(scope: OpenAPI::SCOPE_DEFAULT)]
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/api/spaces/{spaceId}/companies/{companyId}/cbs/requests')]
	public function create(int $spaceId, int $companyId, string $cnpj, string $kind): JSONResponse {
		return $this->respond(fn (string $uid): array => $this->cbs->request($spaceId, $companyId, $cnpj, $kind, $uid));
	}

	/**
	 * Check an open CBS request now and read its file when completed
	 *
	 * @param int $spaceId Workspace identifier
	 * @param int $companyId Company identifier in the workspace
	 * @param int $requestId Request identifier
	 * @param string $cnpj CNPJ of the company, 14 characters
	 * @return JSONResponse<Http::STATUS_OK, LibreFinanceBrAccountingCbsRequest, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND|Http::STATUS_UNPROCESSABLE_ENTITY|Http::STATUS_TOO_MANY_REQUESTS|Http::STATUS_BAD_GATEWAY, LibreFinanceBrAccountingError, array{}>
	 *
	 * 200: Request with its current status
	 * 401: Authentication required
	 * 403: Workspace configuration permission required or module disabled
	 * 404: Workspace, module, company, fiscal profile or request not found
	 * 422: Missing credential, invalid file, or CNPJ that is not the company's
	 * 429: The Receita refused for its limit
	 * 502: The Receita refused or did not answer; the request stays open
	 */
	#[OpenAPI(scope: OpenAPI::SCOPE_DEFAULT)]
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/api/spaces/{spaceId}/companies/{companyId}/cbs/requests/{requestId}/refresh')]
	public function refresh(int $spaceId, int $companyId, int $requestId, string $cnpj): JSONResponse {
		return $this->respond(fn (): array => $this->cbs->refresh($spaceId, $companyId, $cnpj, $requestId));
	}
}
