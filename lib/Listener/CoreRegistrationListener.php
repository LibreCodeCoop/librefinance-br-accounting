<?php
/**
 * SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\LibreFinanceBrAccounting\Listener;

use OCA\LibreFinance\PublicAPI\ModuleDescriptor;
use OCA\LibreFinance\PublicAPI\RegisterAccountSchemesEvent;
use OCA\LibreFinance\PublicAPI\RegisterAccountTemplatesEvent;
use OCA\LibreFinance\PublicAPI\RegisterModulesEvent;
use OCA\LibreFinanceBrAccounting\AppInfo\Application;
use OCA\LibreFinanceBrAccounting\Service\BrazilianChartTemplate;
use OCA\LibreFinanceBrAccounting\Service\ReferentialAccountScheme;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;

/**
 * Registers the module with the LibreFinance core, the Receita Federal
 * referential chart of accounts as an account mapping scheme and the
 * Brazilian starting chart of accounts as a template.
 *
 * @template-implements IEventListener<Event>
 */
final class CoreRegistrationListener implements IEventListener {
	public function __construct(
		private ReferentialAccountScheme $scheme,
		private BrazilianChartTemplate $template,
	) {
	}

	public function handle(Event $event): void {
		if ($event instanceof RegisterModulesEvent) {
			$event->register(new ModuleDescriptor(Application::APP_ID, 'Contabilidade Brasil',
				'Perfil fiscal, credenciais do governo e obrigações contábeis brasileiras (reforma tributária, SPED, EFD-Reinf)',
				Application::APP_ID . '.page.index'));
		} elseif ($event instanceof RegisterAccountSchemesEvent) {
			$event->register($this->scheme);
		} elseif ($event instanceof RegisterAccountTemplatesEvent) {
			$event->register($this->template);
		}
	}
}
