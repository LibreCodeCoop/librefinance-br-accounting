<?php
/**
 * SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\LibreFinanceBrAccounting\Controller;

use OCA\LibreFinanceBrAccounting\ResponseDefinitions;
use OCA\LibreFinanceBrAccounting\Service\AssociateService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\OpenAPI;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Associates of a cooperative company and the associates file of the option
 * for the specific regime of IBS and CBS. Every route needs workspace
 * configuration permission, the company's CNPJ and a cooperative fiscal profile.
 *
 * @psalm-import-type LibreFinanceBrAccountingError from ResponseDefinitions
 * @psalm-import-type LibreFinanceBrAccountingImportError from ResponseDefinitions
 * @psalm-import-type LibreFinanceBrAccountingAssociate from ResponseDefinitions
 * @psalm-import-type LibreFinanceBrAccountingAssociateList from ResponseDefinitions
 * @psalm-import-type LibreFinanceBrAccountingAssociateLog from ResponseDefinitions
 * @psalm-import-type LibreFinanceBrAccountingAssociatesFile from ResponseDefinitions
 * @psalm-import-type LibreFinanceBrAccountingImported from ResponseDefinitions
 * @psalm-import-type LibreFinanceBrAccountingDeleted from ResponseDefinitions
 */
final class AssociateController extends ApiController {
	public function __construct(
		string $appName,
		IRequest $request,
		IUserSession $session,
		private AssociateService $associates,
	) {
		parent::__construct($appName, $request, $session);
	}

	/**
	 * List the associates of a cooperative company
	 *
	 * @param int $spaceId Workspace identifier
	 * @param int $companyId Company identifier in the workspace
	 * @param string $cnpj CNPJ of the company, 14 characters
	 * @return JSONResponse<Http::STATUS_OK, LibreFinanceBrAccountingAssociateList, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND|Http::STATUS_UNPROCESSABLE_ENTITY, LibreFinanceBrAccountingError, array{}>
	 *
	 * 200: Associates ordered by name
	 * 401: Authentication required
	 * 403: Workspace configuration permission required or module disabled
	 * 404: Workspace, module, company or fiscal profile not found
	 * 422: The company is not a cooperative, or CNPJ that is not the company's
	 */
	#[OpenAPI(scope: OpenAPI::SCOPE_DEFAULT)]
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/spaces/{spaceId}/companies/{companyId}/associates')]
	public function index(int $spaceId, int $companyId, string $cnpj): JSONResponse {
		return $this->respond(fn (): array => $this->associates->list($spaceId, $companyId, $cnpj));
	}

	/**
	 * Add an associate
	 *
	 * @param int $spaceId Workspace identifier
	 * @param int $companyId Company identifier in the workspace
	 * @param string $cnpj CNPJ of the company, 14 characters
	 * @param string $taxId CPF or CNPJ of the associate (punctuation is ignored)
	 * @param string $name Name of the associate
	 * @param ?string $admittedOn Admission date (YYYY-MM-DD)
	 * @param ?string $leftOn Withdrawal date (YYYY-MM-DD), not before the admission
	 * @return JSONResponse<Http::STATUS_OK, LibreFinanceBrAccountingAssociate, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND|Http::STATUS_CONFLICT|Http::STATUS_UNPROCESSABLE_ENTITY, LibreFinanceBrAccountingError, array{}>
	 *
	 * 200: Associate added
	 * 401: Authentication required
	 * 403: Workspace configuration permission required or module disabled
	 * 404: Workspace, module, company or fiscal profile not found
	 * 409: An associate with this tax id exists
	 * 422: Invalid tax id, name or dates, or the company is not a cooperative
	 */
	#[OpenAPI(scope: OpenAPI::SCOPE_DEFAULT)]
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/api/spaces/{spaceId}/companies/{companyId}/associates')]
	public function create(int $spaceId, int $companyId, string $cnpj, string $taxId, string $name,
		?string $admittedOn = null, ?string $leftOn = null): JSONResponse {
		return $this->respond(fn (string $uid): array => $this->associates->create($spaceId, $companyId, $cnpj, $taxId,
			$name, $admittedOn, $leftOn, $uid));
	}

	/**
	 * Add many associates at once; nothing is saved when any row is refused
	 *
	 * @param int $spaceId Workspace identifier
	 * @param int $companyId Company identifier in the workspace
	 * @param string $cnpj CNPJ of the company, 14 characters
	 * @param list<array{taxId: string, name: string, admittedOn?: ?string, leftOn?: ?string}> $rows Associates, at most 1000
	 * @return JSONResponse<Http::STATUS_OK, LibreFinanceBrAccountingImported, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND|Http::STATUS_CONFLICT, LibreFinanceBrAccountingError, array{}>|JSONResponse<Http::STATUS_UNPROCESSABLE_ENTITY, LibreFinanceBrAccountingImportError|LibreFinanceBrAccountingError, array{}>
	 *
	 * 200: Associates added
	 * 401: Authentication required
	 * 403: Workspace configuration permission required or module disabled
	 * 404: Workspace, module, company or fiscal profile not found
	 * 409: Concurrent change
	 * 422: Refused rows (errors, by 1-based row), no rows or too many, or the company is not a cooperative
	 */
	#[OpenAPI(scope: OpenAPI::SCOPE_DEFAULT)]
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/api/spaces/{spaceId}/companies/{companyId}/associates/import')]
	public function import(int $spaceId, int $companyId, string $cnpj, array $rows = []): JSONResponse {
		return $this->respond(fn (string $uid): array => $this->associates->import($spaceId, $companyId, $cnpj,
			array_values($rows), $uid));
	}

	/**
	 * Change an associate
	 *
	 * @param int $spaceId Workspace identifier
	 * @param int $companyId Company identifier in the workspace
	 * @param int $associateId Associate identifier
	 * @param string $cnpj CNPJ of the company, 14 characters
	 * @param string $taxId CPF or CNPJ of the associate
	 * @param string $name Name of the associate
	 * @param ?string $admittedOn Admission date (YYYY-MM-DD)
	 * @param ?string $leftOn Withdrawal date (YYYY-MM-DD)
	 * @return JSONResponse<Http::STATUS_OK, LibreFinanceBrAccountingAssociate, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND|Http::STATUS_CONFLICT|Http::STATUS_UNPROCESSABLE_ENTITY, LibreFinanceBrAccountingError, array{}>
	 *
	 * 200: Associate changed; the previous values are kept in the history
	 * 401: Authentication required
	 * 403: Workspace configuration permission required or module disabled
	 * 404: Workspace, module, company, fiscal profile or associate not found
	 * 409: Another associate has this tax id
	 * 422: Invalid tax id, name or dates, or the company is not a cooperative
	 */
	#[OpenAPI(scope: OpenAPI::SCOPE_DEFAULT)]
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'PUT', url: '/api/spaces/{spaceId}/companies/{companyId}/associates/{associateId}')]
	public function update(int $spaceId, int $companyId, int $associateId, string $cnpj, string $taxId, string $name,
		?string $admittedOn = null, ?string $leftOn = null): JSONResponse {
		return $this->respond(fn (string $uid): array => $this->associates->update($spaceId, $companyId, $cnpj,
			$associateId, $taxId, $name, $admittedOn, $leftOn, $uid));
	}

	/**
	 * Remove an associate; the removal is kept in the history
	 *
	 * @param int $spaceId Workspace identifier
	 * @param int $companyId Company identifier in the workspace
	 * @param int $associateId Associate identifier
	 * @param string $cnpj CNPJ of the company, 14 characters
	 * @return JSONResponse<Http::STATUS_OK, LibreFinanceBrAccountingDeleted, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND|Http::STATUS_UNPROCESSABLE_ENTITY, LibreFinanceBrAccountingError, array{}>
	 *
	 * 200: Whether an associate was removed
	 * 401: Authentication required
	 * 403: Workspace configuration permission required or module disabled
	 * 404: Workspace, module, company or fiscal profile not found
	 * 422: The company is not a cooperative, or CNPJ that is not the company's
	 */
	#[OpenAPI(scope: OpenAPI::SCOPE_DEFAULT)]
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'DELETE', url: '/api/spaces/{spaceId}/companies/{companyId}/associates/{associateId}')]
	public function destroy(int $spaceId, int $companyId, int $associateId, string $cnpj): JSONResponse {
		return $this->respond(fn (string $uid): array => $this->associates->delete($spaceId, $companyId, $cnpj,
			$associateId, $uid));
	}

	/**
	 * History of the changes to the associates, newest first (at most 200)
	 *
	 * @param int $spaceId Workspace identifier
	 * @param int $companyId Company identifier in the workspace
	 * @param string $cnpj CNPJ of the company, 14 characters
	 * @return JSONResponse<Http::STATUS_OK, LibreFinanceBrAccountingAssociateLog, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND|Http::STATUS_UNPROCESSABLE_ENTITY, LibreFinanceBrAccountingError, array{}>
	 *
	 * 200: Changes with the values before and after, who and when
	 * 401: Authentication required
	 * 403: Workspace configuration permission required or module disabled
	 * 404: Workspace, module, company or fiscal profile not found
	 * 422: The company is not a cooperative, or CNPJ that is not the company's
	 */
	#[OpenAPI(scope: OpenAPI::SCOPE_DEFAULT)]
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/spaces/{spaceId}/companies/{companyId}/associate-history')]
	public function history(int $spaceId, int $companyId, string $cnpj): JSONResponse {
		return $this->respond(fn (): array => $this->associates->history($spaceId, $companyId, $cnpj));
	}

	/**
	 * Associates file (REG001/REG099) of the associates on a date, or the problems that block it
	 *
	 * @param int $spaceId Workspace identifier
	 * @param int $companyId Company identifier in the workspace
	 * @param string $cnpj CNPJ of the company, 14 characters
	 * @param string $date Reference date (YYYY-MM-DD): associates admitted and not withdrawn on it
	 * @return JSONResponse<Http::STATUS_OK, LibreFinanceBrAccountingAssociatesFile, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND|Http::STATUS_UNPROCESSABLE_ENTITY, LibreFinanceBrAccountingError, array{}>
	 *
	 * 200: The file content, or the problems by associate when the file cannot be made
	 * 401: Authentication required
	 * 403: Workspace configuration permission required or module disabled
	 * 404: Workspace, module, company or fiscal profile not found
	 * 422: Invalid date, or the company is not a cooperative
	 */
	#[OpenAPI(scope: OpenAPI::SCOPE_DEFAULT)]
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/spaces/{spaceId}/companies/{companyId}/associates-file')]
	public function file(int $spaceId, int $companyId, string $cnpj, string $date): JSONResponse {
		return $this->respond(fn (): array => $this->associates->file($spaceId, $companyId, $cnpj, $date));
	}
}
