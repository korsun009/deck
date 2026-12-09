<?php

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Deck\Controller;

use OCA\Deck\NoPermissionException;
use OCA\Deck\Service\CompletedArchiveService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\IRequest;

class CompletedArchiveController extends Controller {
	public function __construct(
		$AppName,
		IRequest $request,
		private CompletedArchiveService $archive,
		private ?string $userId,
	) {
		parent::__construct($AppName, $request);
	}

	#[NoAdminRequired]
	public function archive(string $scope, int $entityId): array {
		return $this->archive->archive($this->requireUser(), $scope, $entityId);
	}

	#[NoAdminRequired]
	public function rules(): array {
		return $this->archive->listRules($this->requireUser());
	}

	#[NoAdminRequired]
	public function rule(string $scope, int $entityId): array {
		return $this->archive->getRule($this->requireUser(), $scope, $entityId);
	}

	#[NoAdminRequired]
	public function saveRule(string $scope, int $entityId, string $mode, ?int $delayHours = null): array {
		return $this->archive->setRule($this->requireUser(), $scope, $entityId, $mode, $delayHours);
	}

	#[NoAdminRequired]
	public function deleteRule(string $scope, int $entityId): array {
		return $this->archive->deleteRule($this->requireUser(), $scope, $entityId);
	}

	#[NoAdminRequired]
	public function targets(string $scope, int $entityId, string $query = ''): array {
		return $this->archive->listTargets($this->requireUser(), $scope, $entityId, $query);
	}

	private function requireUser(): string {
		if ($this->userId === null) {
			throw new NoPermissionException('Permission denied');
		}
		return $this->userId;
	}
}
