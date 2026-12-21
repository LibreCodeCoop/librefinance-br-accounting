<?php
/**
 * SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\LibreFinanceBrAccounting\Controller;

use OCA\LibreFinanceBrAccounting\ResponseDefinitions;
use OCA\LibreFinanceBrAccounting\Service\ObligationService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\OpenAPI;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * @psalm-import-type LibreFinanceBrAccountingError from ResponseDefinitions
 * @psalm-import-type LibreFinanceBrAccountingObligationCalendar from ResponseDefinitions
 */
final class ObligationController extends ApiController {
	public function __construct(
		string $appName,
		IRequest $request,
		IUserSession $session,
		private ObligationService $obligations,
	) {
		parent::__construct($appName, $request, $session);
	}

	/**
	 * List the federal obligations of a company due in a range of months, with their legal deadlines
	 *
	 * @param int $spaceId Workspace identifier
	 * @param int $companyId Company identifier in the workspace
	 * @param string $from First month (YYYY-MM)
	 * @param string $to Last month (YYYY-MM), at most 24 months after the first
	 * @return JSONResponse<Http::STATUS_OK, LibreFinanceBrAccountingObligationCalendar, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND|Http::STATUS_UNPROCESSABLE_ENTITY, LibreFinanceBrAccountingError, array{}>
	 *
	 * 200: Obligations ordered by due date (national business days)
	 * 401: Authentication required
	 * 403: Module disabled for the workspace or the caller
	 * 404: Workspace, module or fiscal profile not found
	 * 422: Invalid month or range
	 */
	#[OpenAPI(scope: OpenAPI::SCOPE_DEFAULT)]
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/spaces/{spaceId}/companies/{companyId}/obligations')]
	public function index(int $spaceId, int $companyId, string $from, string $to): JSONResponse {
		return $this->respond(fn (): array => $this->obligations->calendar($spaceId, $companyId, $from, $to));
	}
}
