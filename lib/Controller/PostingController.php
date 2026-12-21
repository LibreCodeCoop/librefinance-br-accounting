<?php
/**
 * SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\LibreFinanceBrAccounting\Controller;

use OCA\LibreFinanceBrAccounting\ResponseDefinitions;
use OCA\LibreFinanceBrAccounting\Service\PostingService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\OpenAPI;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Postings of the tax assessment in the core ledger: the accounts each role
 * uses and the monthly CBS journals.
 *
 * @psalm-import-type LibreFinanceBrAccountingError from ResponseDefinitions
 * @psalm-import-type LibreFinanceBrAccountingPostingAccounts from ResponseDefinitions
 * @psalm-import-type LibreFinanceBrAccountingPosting from ResponseDefinitions
 * @psalm-import-type LibreFinanceBrAccountingPostingList from ResponseDefinitions
 * @psalm-import-type LibreFinanceBrAccountingCbsPostingPreview from ResponseDefinitions
 * @psalm-import-type LibreFinanceBrAccountingDocumentSync from ResponseDefinitions
 */
final class PostingController extends ApiController {
	public function __construct(
		string $appName,
		IRequest $request,
		IUserSession $session,
		private PostingService $postings,
	) {
		parent::__construct($appName, $request, $session);
	}

	/**
	 * Ledger accounts of a company's tax postings, per role
	 *
	 * @param int $spaceId Workspace identifier
	 * @param int $companyId Company identifier in the workspace
	 * @return JSONResponse<Http::STATUS_OK, LibreFinanceBrAccountingPostingAccounts, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND, LibreFinanceBrAccountingError, array{}>
	 *
	 * 200: Every role, with its configured account or the one the Brazilian chart suggests
	 * 401: Authentication required
	 * 403: Module disabled for the workspace or the caller
	 * 404: Workspace, module or fiscal profile not found
	 */
	#[OpenAPI(scope: OpenAPI::SCOPE_DEFAULT)]
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/spaces/{spaceId}/companies/{companyId}/posting-accounts')]
	public function accounts(int $spaceId, int $companyId): JSONResponse {
		return $this->respond(fn (): array => $this->postings->accounts($spaceId, $companyId));
	}

	/**
	 * Set the ledger accounts of some roles
	 *
	 * @param int $spaceId Workspace identifier
	 * @param int $companyId Company identifier in the workspace
	 * @param string $cnpj CNPJ of the company, 14 characters
	 * @param array<string, int> $accounts Account identifier per role; roles left out are kept
	 * @return JSONResponse<Http::STATUS_OK, LibreFinanceBrAccountingPostingAccounts, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND|Http::STATUS_UNPROCESSABLE_ENTITY, LibreFinanceBrAccountingError, array{}>
	 *
	 * 200: Accounts saved
	 * 401: Authentication required
	 * 403: Workspace configuration permission required or module disabled
	 * 404: Workspace, module, company or fiscal profile not found
	 * 422: Unknown role, invalid account, or CNPJ that is not the company's
	 */
	#[OpenAPI(scope: OpenAPI::SCOPE_DEFAULT)]
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'PUT', url: '/api/spaces/{spaceId}/companies/{companyId}/posting-accounts')]
	public function saveAccounts(int $spaceId, int $companyId, string $cnpj, array $accounts): JSONResponse {
		return $this->respond(fn (string $uid): array => $this->postings->saveAccounts($spaceId, $companyId, $cnpj, $accounts, $uid));
	}

	/**
	 * Postings of a company in the ledger
	 *
	 * @param int $spaceId Workspace identifier
	 * @param int $companyId Company identifier in the workspace
	 * @return JSONResponse<Http::STATUS_OK, LibreFinanceBrAccountingPostingList, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND, LibreFinanceBrAccountingError, array{}>
	 *
	 * 200: The 50 newest postings, the voided ones included
	 * 401: Authentication required
	 * 403: Module disabled for the workspace or the caller
	 * 404: Workspace or module not found
	 */
	#[OpenAPI(scope: OpenAPI::SCOPE_DEFAULT)]
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/spaces/{spaceId}/companies/{companyId}/cbs/postings')]
	public function list(int $spaceId, int $companyId): JSONResponse {
		return $this->respond(fn (): array => $this->postings->list($spaceId, $companyId));
	}

	/**
	 * Monthly CBS posting of a period: what would be posted now and what is posted
	 *
	 * @param int $spaceId Workspace identifier
	 * @param int $companyId Company identifier in the workspace
	 * @param string $period Assessment period (YYYY-MM)
	 * @return JSONResponse<Http::STATUS_OK, LibreFinanceBrAccountingCbsPostingPreview, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND|Http::STATUS_UNPROCESSABLE_ENTITY, LibreFinanceBrAccountingError, array{}>
	 *
	 * 200: Totals in cents, the journals, and the reason when nothing can be posted
	 * 401: Authentication required
	 * 403: Module disabled for the workspace or the caller
	 * 404: Workspace, module or fiscal profile not found
	 * 422: Invalid period
	 */
	#[OpenAPI(scope: OpenAPI::SCOPE_DEFAULT)]
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/spaces/{spaceId}/companies/{companyId}/cbs/postings/{period}')]
	public function preview(int $spaceId, int $companyId, string $period): JSONResponse {
		return $this->respond(fn (): array => $this->postings->preview($spaceId, $companyId, $period));
	}

	/**
	 * Post the monthly CBS journals of a period in the ledger
	 *
	 * The credits appropriated and used in the period, from the files of the
	 * production environment, from the start of the collection on. Posting the same data again
	 * changes nothing; changed data reverses the previous journals and posts
	 * new ones.
	 *
	 * @param int $spaceId Workspace identifier
	 * @param int $companyId Company identifier in the workspace
	 * @param string $period Assessment period (YYYY-MM)
	 * @param string $cnpj CNPJ of the company, 14 characters
	 * @return JSONResponse<Http::STATUS_OK, LibreFinanceBrAccountingPosting, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND|Http::STATUS_CONFLICT|Http::STATUS_UNPROCESSABLE_ENTITY, LibreFinanceBrAccountingError, array{}>
	 *
	 * 200: Posting in force for the period
	 * 401: Authentication required
	 * 403: Ledger permission required or module disabled
	 * 404: Workspace, module, company or fiscal profile not found
	 * 409: Concurrent change
	 * 422: Restricted environment, period before the collection, accounts missing, nothing to post, closed fiscal period or invalid account
	 */
	#[OpenAPI(scope: OpenAPI::SCOPE_DEFAULT)]
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/api/spaces/{spaceId}/companies/{companyId}/cbs/postings/{period}')]
	public function post(int $spaceId, int $companyId, string $period, string $cnpj): JSONResponse {
		return $this->respond(fn (string $uid): array => $this->postings->post($spaceId, $companyId, $cnpj, $period, $uid));
	}

	/**
	 * Post the CBS and IBS of the NFS-e issued in a period
	 *
	 * Reads the authorized NFS-e of the company (production environment)
	 * with competence in the period, posts the CBS and IBS payable of each
	 * one (Dr CBS e IBS sobre serviços, Cr CBS a recolher, Cr IBS a
	 * recolher) and reverses the posting of each note cancelled or replaced
	 * since. Running it again changes only what changed.
	 *
	 * @param int $spaceId Workspace identifier
	 * @param int $companyId Company identifier in the workspace
	 * @param string $period Competence period (YYYY-MM), from the start of the collection (2027-03 by default)
	 * @param string $cnpj CNPJ of the company, 14 characters
	 * @return JSONResponse<Http::STATUS_OK, LibreFinanceBrAccountingDocumentSync, array{}>|JSONResponse<Http::STATUS_UNAUTHORIZED|Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND|Http::STATUS_CONFLICT|Http::STATUS_UNPROCESSABLE_ENTITY|Http::STATUS_BAD_GATEWAY, LibreFinanceBrAccountingError, array{}>
	 *
	 * 200: Counts of the documents read, posted, reversed and unchanged
	 * 401: Authentication required
	 * 403: Ledger or reports permission required, or module disabled
	 * 404: Workspace, module, company or fiscal profile not found
	 * 409: Concurrent change
	 * 422: Restricted environment, period before the collection, accounts missing, NFS-e app or core version missing, closed fiscal period
	 * 502: The NFS-e source failed
	 */
	#[OpenAPI(scope: OpenAPI::SCOPE_DEFAULT)]
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/api/spaces/{spaceId}/companies/{companyId}/nfse-postings/{period}')]
	public function syncDocuments(int $spaceId, int $companyId, string $period, string $cnpj): JSONResponse {
		return $this->respond(fn (string $uid): array => $this->postings->syncDocuments($spaceId, $companyId, $cnpj, $period, $uid));
	}
}
