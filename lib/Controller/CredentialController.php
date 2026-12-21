<?php
/**
 * SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\LibreFinanceBrAccounting\Controller;

use OCA\LibreFinanceBrAccounting\ResponseDefinitions;
use OCA\LibreFinanceBrAccounting\Service\CredentialService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\OpenAPI;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * @psalm-import-type LibreFinanceBrAccountingError from ResponseDefinitions
 * @psalm-import-type LibreFinanceBrAccountingCredential from ResponseDefinitions
 * @psalm-import-type LibreFinanceBrAccountingCredentialList from ResponseDefinitions
 * @psalm-import-type LibreFinanceBrAccountingDeleted from ResponseDefinitions
 */
final class CredentialController extends ApiController {
	public function __construct(
		string $appName,
		IRequest $request,
		IUserSession $session,
		private CredentialService $credentials,
	) {
		parent::__construct($appName, $request, $session);
	}

	/**
	 * List the government API credentials of a company; secrets are never returned
	 *
	 * @param int $spaceId Workspace identifier
	 * @param int $companyId Company identifier in the workspace
	 * @return JSONResponse<Http::STATUS_OK, LibreFinanceBrAccountingCredentialList, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND|Http::STATUS_UNPROCESSABLE_ENTITY, LibreFinanceBrAccountingError, array{}>
	 *
	 * 200: Credentials by kind and environment, with whether a secret is stored
	 * 401: Authentication required
	 * 403: Workspace configuration permission required or module disabled
	 * 404: Workspace or module not found
	 * 422: Invalid request
	 */
	#[OpenAPI(scope: OpenAPI::SCOPE_DEFAULT)]
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/spaces/{spaceId}/companies/{companyId}/credentials')]
	public function index(int $spaceId, int $companyId): JSONResponse {
		return $this->respond(fn (): array => $this->credentials->list($spaceId, $companyId));
	}

	/**
	 * Save a government API credential of a company
	 *
	 * @param int $spaceId Workspace identifier
	 * @param int $companyId Company identifier in the workspace
	 * @param string $kind rfb_integra (Receita Federal) or cgibs (Comitê Gestor do IBS)
	 * @param string $environment restricted or production
	 * @param string $cnpj CNPJ of the company, 14 digits; must match the company and its fiscal profile
	 * @param string $clientId Client id generated in the government portal
	 * @param ?string $clientSecret Client secret, stored encrypted in the Nextcloud credentials manager; null keeps the stored one while the client id stays the same
	 * @return JSONResponse<Http::STATUS_OK, LibreFinanceBrAccountingCredential, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND|Http::STATUS_CONFLICT|Http::STATUS_UNPROCESSABLE_ENTITY, LibreFinanceBrAccountingError, array{}>
	 *
	 * 200: Credential saved
	 * 401: Authentication required
	 * 403: Workspace configuration permission required or module disabled
	 * 404: Workspace, module, company or fiscal profile not found
	 * 409: Concurrent first save
	 * 422: Invalid kind, environment, client id or secret, a secret is required, or CNPJ that is not the company's
	 */
	#[OpenAPI(scope: OpenAPI::SCOPE_DEFAULT)]
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'PUT', url: '/api/spaces/{spaceId}/companies/{companyId}/credentials/{kind}/{environment}')]
	public function update(int $spaceId, int $companyId, string $kind, string $environment, string $cnpj,
		string $clientId, #[\SensitiveParameter] ?string $clientSecret = null): JSONResponse {
		return $this->respond(fn (string $uid): array => $this->credentials->save($spaceId, $companyId, $cnpj, $kind,
			$environment, $clientId, $clientSecret, $uid));
	}

	/**
	 * Remove a government API credential of a company and its secret
	 *
	 * @param int $spaceId Workspace identifier
	 * @param int $companyId Company identifier in the workspace
	 * @param string $kind rfb_integra or cgibs
	 * @param string $environment restricted or production
	 * @param string $cnpj CNPJ of the company, 14 digits; must match the company and its fiscal profile
	 * @return JSONResponse<Http::STATUS_OK, LibreFinanceBrAccountingDeleted, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND|Http::STATUS_UNPROCESSABLE_ENTITY, LibreFinanceBrAccountingError, array{}>
	 *
	 * 200: Whether a credential was removed
	 * 401: Authentication required
	 * 403: Workspace configuration permission required or module disabled
	 * 404: Workspace, module, company or fiscal profile not found
	 * 422: Invalid kind or environment, or CNPJ that is not the company's
	 */
	#[OpenAPI(scope: OpenAPI::SCOPE_DEFAULT)]
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'DELETE', url: '/api/spaces/{spaceId}/companies/{companyId}/credentials/{kind}/{environment}')]
	public function destroy(int $spaceId, int $companyId, string $kind, string $environment, string $cnpj): JSONResponse {
		return $this->respond(fn (): array => $this->credentials->delete($spaceId, $companyId, $cnpj, $kind, $environment));
	}
}
