<?php

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Deck\Cron;

use OCA\Deck\Service\CompletedArchiveService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use OCP\BackgroundJob\TimedJob;
use OCP\IUserManager;

class AutoArchive extends TimedJob {
	public function __construct(
		ITimeFactory $time,
		private CompletedArchiveService $archive,
		private IUserManager $users,
		private IJobList $jobs,
	) {
		parent::__construct($time);
		$this->setInterval(5 * 60);
	}

	protected function run($argument): void {
		$userId = $argument['userId'];
		$user = $this->users->get($userId);
		if ($user === null) {
			$this->jobs->remove(self::class, $argument);
			return;
		}
		if ($user->isEnabled()) {
			$this->archive->runForUser($userId, $this->time->getTime());
		}
	}
}
