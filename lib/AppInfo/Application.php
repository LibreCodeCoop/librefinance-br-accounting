<?php
/**
 * SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\LibreFinanceBrAccounting\AppInfo;

use OCA\LibreFinance\PublicAPI\RegisterAccountSchemesEvent;
use OCA\LibreFinance\PublicAPI\RegisterAccountTemplatesEvent;
use OCA\LibreFinance\PublicAPI\RegisterModulesEvent;
use OCA\LibreFinanceBrAccounting\Http\HttpTransport;
use OCA\LibreFinanceBrAccounting\Http\NextcloudHttpTransport;
use OCA\LibreFinanceBrAccounting\Http\NextcloudTokenCache;
use OCA\LibreFinanceBrAccounting\Http\TokenCache;
use OCA\LibreFinanceBrAccounting\Listener\CoreRegistrationListener;
use OCA\LibreFinanceBrAccounting\Listener\ScreensListener;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

final class Application extends App implements IBootstrap {
	public const APP_ID = 'librefinance_br_accounting';

	/**
	 * Trusted, server-owned opt-in: the production environment of the
	 * government APIs is available only when the administrator sets this
	 * system value to boolean true. No request can enable it.
	 */
	public const PRODUCTION_CONFIG_KEY = 'librefinance_br_accounting_production';

	public function __construct(array $urlParams = []) {
		parent::__construct(self::APP_ID, $urlParams);
	}

	public function register(IRegistrationContext $context): void {
		// The events belong to the LibreFinance core; without it the app loads and does nothing.
		$context->registerEventListener(RegisterModulesEvent::class, CoreRegistrationListener::class);
		$context->registerEventListener(RegisterAccountSchemesEvent::class, CoreRegistrationListener::class);
		$context->registerEventListener(RegisterAccountTemplatesEvent::class, CoreRegistrationListener::class);
		// Core 0.18.80+: the screens of this app (class name as a string: older cores lack it).
		$context->registerEventListener('OCA\\LibreFinance\\PublicAPI\\LoadModuleScreensEvent', ScreensListener::class);
		$context->registerServiceAlias(HttpTransport::class, NextcloudHttpTransport::class);
		$context->registerServiceAlias(TokenCache::class, NextcloudTokenCache::class);
		$context->registerServiceAlias(\OCA\LibreFinanceBrAccounting\Service\FiscalDocumentReader::class,
			\OCA\LibreFinanceBrAccounting\Service\CoreFiscalDocumentReader::class);
	}

	public function boot(IBootContext $context): void {
	}
}
