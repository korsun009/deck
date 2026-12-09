<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Deck\Controller;

use OCA\Deck\Db\Label;
use OCA\Deck\Db\PersonalLabel;
use OCA\Deck\Service\PersonalLabelService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\IRequest;

class PersonalLabelController extends Controller {
	public function __construct(
		string $appName,
		IRequest $request,
		private PersonalLabelService $personalLabelService,
	) {
		parent::__construct($appName, $request);
	}

	/** @return PersonalLabel[] */
	#[NoAdminRequired]
	public function index(): array {
		return $this->personalLabelService->findAll();
	}

	#[NoAdminRequired]
	public function create(string $title, string $color): PersonalLabel {
		return $this->personalLabelService->create($title, $color);
	}

	#[NoAdminRequired]
	public function update(int $id, string $title, string $color): PersonalLabel {
		return $this->personalLabelService->update($id, $title, $color);
	}

	#[NoAdminRequired]
	public function delete(int $id): DataResponse {
		$this->personalLabelService->delete($id);
		return new DataResponse([], Http::STATUS_NO_CONTENT);
	}

	#[NoAdminRequired]
	public function board(int $boardId): array {
		return $this->personalLabelService->readBoard($boardId);
	}

	#[NoAdminRequired]
	public function addToBoard(int $id, int $boardId): Label {
		return $this->personalLabelService->addToBoard($id, $boardId);
	}
}
