<?php
/**
 * SPDX-FileCopyrightText: 2026 LibreCode Coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\LibreFinanceBrAccounting\BackgroundJob;

use OCA\LibreFinanceBrAccounting\Service\CbsAssessmentService;
use OCA\LibreFinanceBrAccounting\Service\DarfService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJob;
use OCP\BackgroundJob\TimedJob;

/**
 * Follows the open CBS and DARF requests every 10 minutes and reads the files of the
 * completed ones. It never sends a new request to the Receita.
 */
final class FollowCbsRequests extends TimedJob {
	public function __construct(
		ITimeFactory $time,
		private CbsAssessmentService $cbs,
		private DarfService $darfs,
	) {
		parent::__construct($time);
		$this->setInterval(600);
		$this->setTimeSensitivity(IJob::TIME_SENSITIVE);
	}

	protected function run($argument): void {
		$this->cbs->refreshOpen();
		$this->darfs->refreshOpen();
	}
}
