<?php
/**
 * SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\LibreFinanceBrAccounting\Listener;

use OCA\LibreFinance\PublicAPI\LoadModuleScreensEvent;
use OCA\LibreFinanceBrAccounting\AppInfo\Application;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\Util;

/**
 * Adds the script and the style of this app's screens to the LibreFinance
 * page (core 0.18.80 or later; an older core never dispatches the event).
 *
 * @template-implements IEventListener<Event>
 */
final class ScreensListener implements IEventListener {
	public const SCRIPT = Application::APP_ID . '-screens';

	public function handle(Event $event): void {
		if (!$event instanceof LoadModuleScreensEvent) {
			return;
		}
		$event->addScript(Application::APP_ID, self::SCRIPT);
		Util::addStyle(Application::APP_ID, self::SCRIPT);
	}
}
