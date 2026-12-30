<?php
/**
 * SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\LibreFinanceBrAccounting\Controller;

use OCA\LibreFinanceBrAccounting\ResponseDefinitions;
use OCA\LibreFinanceBrAccounting\Service\ProfileService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\OpenAPI;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * @psalm-import-type LibreFinanceBrAccountingError from ResponseDefinitions
 * @psalm-import-type LibreFinanceBrAccountingProfile from ResponseDefinitions
 * @psalm-import-type LibreFinanceBrAccountingProfileList from ResponseDefinitions
 */
final class ProfileController extends ApiController {
	public function __construct(
		string $appName,
		IRequest $request,
		IUserSession $session,
		private ProfileService $profiles,
	) {
		parent::__construct($appName, $request, $session);
	}

	/**
	 * List the fiscal profiles of the companies of a workspace
	 *
	 * @param int $spaceId Workspace identifier
	 * @return JSONResponse<Http::STATUS_OK, LibreFinanceBrAccountingProfileList, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND|Http::STATUS_UNPROCESSABLE_ENTITY, LibreFinanceBrAccountingError, array{}>
	 *
	 * 200: Profiles ordered by company, and whether the administrator allows the production environment
	 * 401: Authentication required
	 * 403: Module disabled for the workspace or the caller
	 * 404: Workspace or module not found
	 * 422: Invalid request
	 */
	#[OpenAPI(scope: OpenAPI::SCOPE_DEFAULT)]
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/spaces/{spaceId}/profiles')]
	public function index(int $spaceId): JSONResponse {
		return $this->respond(fn (): array => $this->profiles->list($spaceId));
	}

	/**
	 * Save the fiscal profile of a company
	 *
	 * @param int $spaceId Workspace identifier
	 * @param int $companyId Company identifier in the workspace
	 * @param string $cnpj CNPJ of the company, 14 digits; must match the company
	 * @param string $taxRegime mei, simples_nacional, lucro_presumido or lucro_real
	 * @param bool $cooperative Whether the company is a cooperative
	 * @param ?int $cooperativeRegimeYear First year of the cooperative specific regime of CBS/IBS, only for cooperatives
	 * @param string $environment restricted (government test environment) or production, which the administrator must allow
	 * @param ?string $meiOpenedOn Opening date of an MEI (YYYY-MM-DD), required for the mei regime
	 * @param bool $meiCargo Whether an MEI is a cargo carrier (transportador autônomo de cargas), with its own limit
	 * @return JSONResponse<Http::STATUS_OK, LibreFinanceBrAccountingProfile, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND|Http::STATUS_CONFLICT|Http::STATUS_UNPROCESSABLE_ENTITY, LibreFinanceBrAccountingError, array{}>
	 *
	 * 200: Profile saved
	 * 401: Authentication required
	 * 403: Workspace configuration permission required or module disabled
	 * 404: Workspace, module or company not found
	 * 409: Concurrent first save
	 * 422: Invalid regime, year, opening date or environment, production not allowed, or CNPJ that is not the company's
	 */
	#[OpenAPI(scope: OpenAPI::SCOPE_DEFAULT)]
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'PUT', url: '/api/spaces/{spaceId}/companies/{companyId}/profile')]
	public function update(int $spaceId, int $companyId, string $cnpj, string $taxRegime, bool $cooperative = false,
		?int $cooperativeRegimeYear = null, string $environment = 'restricted',
		?string $meiOpenedOn = null, bool $meiCargo = false): JSONResponse {
		return $this->respond(fn (string $uid): array => $this->profiles->save($spaceId, $companyId, $cnpj, $taxRegime,
			$cooperative, $cooperativeRegimeYear, $environment, $uid, $meiOpenedOn, $meiCargo));
	}
}
