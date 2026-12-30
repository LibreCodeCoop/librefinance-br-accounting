<?php
/**
 * SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\LibreFinanceBrAccounting\Controller;

use OCA\LibreFinanceBrAccounting\ResponseDefinitions;
use OCA\LibreFinanceBrAccounting\Service\MeiRevenueService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\OpenAPI;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * @psalm-import-type LibreFinanceBrAccountingError from ResponseDefinitions
 * @psalm-import-type LibreFinanceBrAccountingMeiYear from ResponseDefinitions
 */
final class MeiController extends ApiController {
	public function __construct(
		string $appName,
		IRequest $request,
		IUserSession $session,
		private MeiRevenueService $revenue,
	) {
		parent::__construct($appName, $request, $session);
	}

	/**
	 * Get the gross revenue of an MEI in a year, products and services apart, against the legal limit
	 *
	 * @param int $spaceId Workspace identifier
	 * @param int $companyId Company identifier in the workspace
	 * @param int $year Calendar year, 2026 or later
	 * @return JSONResponse<Http::STATUS_OK, LibreFinanceBrAccountingMeiYear, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND|Http::STATUS_UNPROCESSABLE_ENTITY, LibreFinanceBrAccountingError, array{}>
	 *
	 * 200: Months from the opening, totals and limit, in BRL cents
	 * 401: Authentication required
	 * 403: Report permission required or module disabled
	 * 404: Workspace, module or fiscal profile not found
	 * 422: The company is not an MEI, or a year before its opening or before 2026
	 */
	#[OpenAPI(scope: OpenAPI::SCOPE_DEFAULT)]
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/spaces/{spaceId}/companies/{companyId}/mei/revenue')]
	public function index(int $spaceId, int $companyId, int $year): JSONResponse {
		return $this->respond(fn (): array => $this->revenue->year($spaceId, $companyId, $year));
	}

	/**
	 * Record the gross revenue of an MEI in a month, replacing the one recorded before
	 *
	 * @param int $spaceId Workspace identifier
	 * @param int $companyId Company identifier in the workspace
	 * @param string $period Month (YYYY-MM), from the opening to the current one
	 * @param string $cnpj CNPJ of the company, 14 digits; must match the company
	 * @param int $products Trade, industry, meals and transport between municipalities, in BRL cents
	 * @param int $services Services, in BRL cents
	 * @return JSONResponse<Http::STATUS_OK, LibreFinanceBrAccountingMeiYear, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND|Http::STATUS_CONFLICT|Http::STATUS_UNPROCESSABLE_ENTITY, LibreFinanceBrAccountingError, array{}>
	 *
	 * 200: Revenue recorded; the year of the month
	 * 401: Authentication required
	 * 403: Workspace configuration permission required or module disabled
	 * 404: Workspace, module, company or fiscal profile not found
	 * 409: Concurrent first record of the month
	 * 422: The company is not an MEI, or an invalid month or amount
	 */
	#[OpenAPI(scope: OpenAPI::SCOPE_DEFAULT)]
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'PUT', url: '/api/spaces/{spaceId}/companies/{companyId}/mei/revenue/{period}')]
	public function update(int $spaceId, int $companyId, string $period, string $cnpj, int $products,
		int $services): JSONResponse {
		return $this->respond(fn (string $uid): array => $this->revenue->record($spaceId, $companyId, $cnpj, $period,
			$products, $services, $uid));
	}
}
