<?php

/**
 * SPDX-FileCopyrightText: 2016 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Deck\Service;

use OCA\Deck\BadRequestException;
use OCA\Deck\Db\Acl;
use OCA\Deck\Db\ChangeHelper;
use OCA\Deck\Db\Label;
use OCA\Deck\Db\LabelMapper;
use OCA\Deck\Db\StackMapper;
use OCA\Deck\StatusException;
use OCA\Deck\Validators\LabelServiceValidator;
use OCP\DB\Exception as DbException;

class LabelService {

	public function __construct(
		private LabelMapper $labelMapper,
		private PermissionService $permissionService,
		private BoardService $boardService,
		private ChangeHelper $changeHelper,
		private LabelServiceValidator $labelServiceValidator,
		private StackMapper $stackMapper,
	) {
	}

	/**
	 * @throws \OCA\Deck\NoPermissionException
	 * @throws \OCP\AppFramework\Db\DoesNotExistException
	 * @throws \OCP\AppFramework\Db\MultipleObjectsReturnedException
	 * @throws BadRequestException
	 */
	public function find(int $labelId): Label {
		$this->permissionService->checkPermission($this->labelMapper, $labelId, Acl::PERMISSION_READ);
		return $this->labelMapper->find($labelId);
	}

	/**
	 * @throws StatusException
	 * @throws \OCA\Deck\NoPermissionException
	 * @throws \OCP\AppFramework\Db\DoesNotExistException
	 * @throws \OCP\AppFramework\Db\MultipleObjectsReturnedException
	 * @throws BadRequestException
	 */
	public function create(string $title, string $color, int $boardId, ?int $stackId = null): Label {
		$this->labelServiceValidator->check(compact('title', 'color', 'boardId'));

		$this->permissionService->checkPermission(null, $boardId, Acl::PERMISSION_MANAGE);

		if ($stackId !== null) {
			$stack = $this->stackMapper->find($stackId);
			if ($stack->getBoardId() !== $boardId || $stack->getDeletedAt()) {
				throw new BadRequestException('Invalid list for this board.');
			}
		}
		$this->checkUniqueTitle($boardId, $title, $stackId);

		if ($this->boardService->isArchived(null, $boardId)) {
			throw new StatusException('Operation not allowed. This board is archived.');
		}
		$label = new Label();
		$label->setTitle($title);
		$label->setColor($color);
		$label->setBoardId($boardId);
		if ($stackId !== null) {
			$label->setStackId($stackId);
		}
		try {
			$label = $this->labelMapper->insert($label);
		} catch (DbException $e) {
			throw $this->translateUniqueError($e, $stackId);
		}
		$this->changeHelper->boardChanged($boardId);

		return $label;
	}

	public function cloneLabelIfNotExists(int $labelId, int $targetBoardId): Label {
		$this->permissionService->checkPermission(null, $targetBoardId, Acl::PERMISSION_MANAGE);
		$boardLabels = $this->boardService->find($targetBoardId)->getLabels() ?? [];
		$originLabel = $this->find($labelId);
		$filteredValues = array_values(array_filter($boardLabels, fn (Label $item) => $item->getStackId() === null && $item->getTitle() === $originLabel->getTitle()));
		if (empty($filteredValues)) {
			return $this->create($originLabel->getTitle(), $originLabel->getColor(), $targetBoardId);
		}

		return $filteredValues[0];
	}

	/**
	 * @throws StatusException
	 * @throws \OCA\Deck\NoPermissionException
	 * @throws \OCP\AppFramework\Db\DoesNotExistException
	 * @throws \OCP\AppFramework\Db\MultipleObjectsReturnedException
	 * @throws BadRequestException
	 */
	public function delete(int $id): Label {
		$this->labelServiceValidator->check(compact('id'));

		$this->permissionService->checkPermission($this->labelMapper, $id, Acl::PERMISSION_MANAGE);
		if ($this->boardService->isArchived($this->labelMapper, $id)) {
			throw new StatusException('Operation not allowed. This board is archived.');
		}
		$label = $this->labelMapper->delete($this->find($id));
		$this->changeHelper->boardChanged($label->getBoardId());

		return $label;
	}

	/**
	 * @throws StatusException
	 * @throws \OCA\Deck\NoPermissionException
	 * @throws \OCP\AppFramework\Db\DoesNotExistException
	 * @throws \OCP\AppFramework\Db\MultipleObjectsReturnedException
	 * @throws BadRequestException
	 */
	public function update(int $id, string $title, string $color): Label {
		$this->labelServiceValidator->check(compact('title', 'color', 'id'));

		$this->permissionService->checkPermission($this->labelMapper, $id, Acl::PERMISSION_MANAGE);

		$label = $this->find($id);

		$this->checkUniqueTitle($label->getBoardId(), $title, $label->getStackId(), $label->getId());

		if ($this->boardService->isArchived($this->labelMapper, $id)) {
			throw new StatusException('Operation not allowed. This board is archived.');
		}

		if ($label->getTitle() !== $title || $label->getColor() !== $color) {
			$label->setPersonalLabelId(null);
		}
		$label->setTitle($title);
		$label->setColor($color);
		try {
			$label = $this->labelMapper->update($label);
		} catch (DbException $e) {
			throw $this->translateUniqueError($e, $label->getStackId());
		}
		$this->changeHelper->boardChanged($label->getBoardId());

		return $label;
	}

	private function checkUniqueTitle(int $boardId, string $title, ?int $stackId, ?int $excludeId = null): void {
		if ($this->labelMapper->existsByBoardIdAndTitle($boardId, $title, $excludeId, $stackId)) {
			throw new BadRequestException($stackId === null ? 'title must be unique' : 'list-label-title');
		}
	}

	private function translateUniqueError(DbException $e, ?int $stackId): \Throwable {
		if ($stackId !== null && $e->getReason() === DbException::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
			return new BadRequestException('list-label-title');
		}
		return $e;
	}
}
