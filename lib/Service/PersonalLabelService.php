<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Deck\Service;

use OCA\Deck\Db\Acl;
use OCA\Deck\Db\ChangeHelper;
use OCA\Deck\Db\Label;
use OCA\Deck\Db\LabelMapper;
use OCA\Deck\Db\PersonalLabel;
use OCA\Deck\Db\PersonalLabelMapper;
use OCA\Deck\Db\StackMapper;
use OCA\Deck\Exceptions\ConflictException;
use OCA\Deck\NoPermissionException;
use OCA\Deck\StatusException;
use OCA\Deck\Validators\LabelServiceValidator;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\DB\Exception as DbException;
use OCP\IDBConnection;
use Throwable;

class PersonalLabelService {
	public function __construct(
		private PersonalLabelMapper $personalLabelMapper,
		private LabelMapper $labelMapper,
		private PermissionService $permissionService,
		private BoardService $boardService,
		private LabelServiceValidator $validator,
		private ChangeHelper $changeHelper,
		private IDBConnection $connection,
		private ?string $userId,
		private StackMapper $stackMapper,
	) {
	}

	/** @return PersonalLabel[] */
	public function findAll(): array {
		return $this->personalLabelMapper->findByOwner($this->requireUser());
	}

	public function readBoard(int $boardId): array {
		$board = $this->boardService->find($boardId, false);
		$ownIds = array_fill_keys(array_map(fn (PersonalLabel $label) => $label->getId(), $this->findAll()), true);
		$labels = $this->labelMapper->findAll($boardId);
		$links = [];
		foreach ($labels as $label) {
			$personalId = $label->getPersonalLabelId();
			if ($personalId !== null && isset($ownIds[$personalId])) {
				$links[$label->getId()] = $personalId;
			}
		}

		return [
			'canManage' => !$board->getArchived() && $this->permissionService->getPermissions($boardId)[Acl::PERMISSION_MANAGE],
			'labels' => $labels,
			'links' => $links,
			'stacks' => $this->stackMapper->findAll($boardId),
		];
	}

	public function create(string $title, string $color): PersonalLabel {
		$owner = $this->requireUser();
		$title = trim($title);
		$this->validator->check(compact('title', 'color'));

		$label = new PersonalLabel();
		$label->setOwner($owner);
		$label->setTitle($title);
		$label->setColor($color);
		try {
			return $this->personalLabelMapper->insert($label);
		} catch (DbException $e) {
			throw $this->translateUniqueError($e);
		}
	}

	public function update(int $id, string $title, string $color): PersonalLabel {
		$owner = $this->requireUser();
		$title = trim($title);
		$this->validator->check(compact('title', 'color'));

		try {
			[$label, $changedBoards] = $this->transaction(function () use ($id, $owner, $title, $color): array {
				$label = $this->personalLabelMapper->lockOwned($id, $owner);
				if ($label->getTitle() === $title && $label->getColor() === $color) {
					return [$label, []];
				}
				$label->setTitle($title);
				$label->setColor($color);
				$label = $this->personalLabelMapper->update($label);

				$changedBoards = [];
				foreach ($this->labelMapper->findByPersonalLabel($id) as $projection) {
					$boardId = $projection->getBoardId();
					try {
						$this->permissionService->checkPermission(null, $boardId, Acl::PERMISSION_MANAGE);
						$board = $this->boardService->find($boardId, false);
						if ($board->getArchived()) {
							$this->labelMapper->detachProjections($id, $projection->getId());
							continue;
						}
					} catch (DoesNotExistException|NoPermissionException) {
						$this->labelMapper->detachProjections($id, $projection->getId());
						continue;
					}
					if ($this->labelMapper->existsByBoardIdAndTitle($boardId, $title, $projection->getId())) {
						throw new ConflictException('board-label-title', ['boardTitle' => $board->getTitle()]);
					}
					if ($this->labelMapper->updateProjection($projection, $label)) {
						$changedBoards[] = $boardId;
					}
				}
				return [$label, $changedBoards];
			});
		} catch (DbException $e) {
			throw $this->translateUniqueError($e);
		}

		foreach ($changedBoards as $boardId) {
			$this->changeHelper->boardChanged($boardId);
		}
		return $label;
	}

	public function addToBoard(int $id, int $boardId): Label {
		$owner = $this->requireUser();
		$this->permissionService->checkPermission(null, $boardId, Acl::PERMISSION_MANAGE);
		$board = $this->boardService->find($boardId, false);
		if ($board->getArchived()) {
			throw new StatusException('Operation not allowed. This board is archived.');
		}

		[$label, $created] = $this->transaction(function () use ($owner, $id, $boardId, $board): array {
			$personalLabel = $this->personalLabelMapper->lockOwned($id, $owner);
			foreach ($this->labelMapper->findAll($boardId) as $existingLabel) {
				if ($existingLabel->getPersonalLabelId() === $id) {
					return [$existingLabel, false];
				}
			}
			if ($this->labelMapper->existsByBoardIdAndTitle($boardId, $personalLabel->getTitle())) {
				throw new ConflictException('board-label-title', ['boardTitle' => $board->getTitle()]);
			}
			$label = new Label();
			$label->setTitle($personalLabel->getTitle());
			$label->setColor($personalLabel->getColor());
			$label->setBoardId($boardId);
			$label->setPersonalLabelId($id);
			return [$this->labelMapper->insert($label), true];
		});

		if ($created) {
			$this->changeHelper->boardChanged($boardId);
		}
		return $label;
	}

	public function delete(int $id): void {
		$this->deleteOwned($id, $this->requireUser());
	}

	public function deleteByOwner(string $owner): void {
		foreach ($this->personalLabelMapper->findByOwner($owner) as $label) {
			try {
				$this->deleteOwned($label->getId(), $owner);
			} catch (DoesNotExistException) {
				// The catalog entry was removed concurrently.
			}
		}
	}

	private function deleteOwned(int $id, string $owner): void {
		$this->transaction(function () use ($id, $owner): void {
			$label = $this->personalLabelMapper->lockOwned($id, $owner);
			$this->labelMapper->detachProjections($id);
			$this->personalLabelMapper->delete($label);
		});
	}

	private function requireUser(): string {
		if ($this->userId === null || $this->userId === '') {
			throw new NoPermissionException('Permission denied');
		}
		return $this->userId;
	}

	private function translateUniqueError(DbException $exception): DbException|ConflictException {
		if ($exception->getReason() === DbException::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
			return new ConflictException('personal-label-title');
		}
		return $exception;
	}

	private function transaction(callable $change): mixed {
		$this->connection->beginTransaction();
		try {
			$result = $change();
			$this->connection->commit();
			return $result;
		} catch (Throwable $exception) {
			$this->connection->rollBack();
			throw $exception;
		}
	}
}
