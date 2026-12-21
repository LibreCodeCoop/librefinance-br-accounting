<?php
/**
 * SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\LibreFinanceBrAccounting\Controller;

use DomainException;
use OCA\LibreFinance\PublicAPI\FinanceApi;
use OCA\LibreFinanceBrAccounting\AppInfo\Application;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\OpenAPI;
use OCP\AppFramework\Http\NotFoundResponse;
use OCP\AppFramework\Http\RedirectResponse;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;
use OCP\IURLGenerator;

/**
 * Module link from the LibreFinance module list. The screens live in the one
 * LibreFinance interface (view brAccounting); this only checks the module and
 * redirects there, never to a URL taken from the request.
 */
final class PageController extends Controller {
	public function __construct(
		string $appName,
		IRequest $request,
		private FinanceApi $finance,
		private IURLGenerator $urls,
	) {
		parent::__construct($appName, $request);
	}

	#[OpenAPI(scope: OpenAPI::SCOPE_IGNORE)]
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[FrontpageRoute(verb: 'GET', url: '/spaces/{spaceId}')]
	public function index(int $spaceId): Response {
		try {
			$this->finance->requireModule($spaceId, Application::APP_ID);
		} catch (DomainException) {
			return new NotFoundResponse();
		}
		return new RedirectResponse($this->urls->linkToRoute('librefinance.page.index')
			. '?spaceId=' . $spaceId . '&view=brAccounting');
	}
}
