<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Deck\Service;

use OCA\Deck\Db\Acl;
use OCA\Deck\Db\Board;
use OCA\Deck\Db\ChangeHelper;
use OCA\Deck\Db\Label;
use OCA\Deck\Db\LabelMapper;
use OCA\Deck\Db\PersonalLabel;
use OCA\Deck\Db\PersonalLabelMapper;
use OCA\Deck\Db\StackMapper;
use OCA\Deck\NoPermissionException;
use OCA\Deck\Validators\LabelServiceValidator;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use Test\TestCase;

class PersonalLabelServiceTest extends TestCase {
	private PersonalLabelMapper&MockObject $personalLabels;
	private LabelMapper&MockObject $labels;
	private PermissionService&MockObject $permissions;
	private BoardService&MockObject $boards;
	private ChangeHelper&MockObject $changes;
	private IDBConnection&MockObject $connection;
	private PersonalLabelService $service;

	public function setUp(): void {
		parent::setUp();
		$this->personalLabels = $this->createMock(PersonalLabelMapper::class);
		$this->labels = $this->createMock(LabelMapper::class);
		$this->permissions = $this->createMock(PermissionService::class);
		$this->boards = $this->createMock(BoardService::class);
		$this->changes = $this->createMock(ChangeHelper::class);
		$this->connection = $this->createMock(IDBConnection::class);
		$this->service = new PersonalLabelService(
			$this->personalLabels,
			$this->labels,
			$this->permissions,
			$this->boards,
			new LabelServiceValidator(),
			$this->changes,
			$this->connection,
			'owner',
			$this->createMock(StackMapper::class),
		);
	}

	public function testBoardHubOnlyDisclosesLinksToOwnTags(): void {
		$board = new Board();
		$board->setArchived(false);
		$this->boards->expects(self::once())->method('find')->with(10, false)->willReturn($board);
		$this->labels->expects(self::once())->method('findAll')->with(10)->willReturn([
			$this->projection(21, 10, 7),
			$this->projection(22, 10, 8),
		]);
		$this->personalLabels->expects(self::once())->method('findByOwner')->with('owner')->willReturn([$this->personalLabel()]);
		$this->permissions->method('getPermissions')->with(10)->willReturn([Acl::PERMISSION_MANAGE => false]);

		$response = $this->service->readBoard(10);
		self::assertFalse($response['canManage']);
		self::assertSame([21 => 7], $response['links']);
		self::assertCount(2, $response['labels']);
		self::assertArrayNotHasKey('personalLabelId', $response['labels'][0]->jsonSerialize());
	}

	public function testUpdatePreservesLabelOnBoardWhereManagePermissionWasRevoked(): void {
		$personal = $this->personalLabel();
		$editable = $this->projection(21, 10, 7);
		$readOnly = $this->projection(22, 20, 7);
		$this->personalLabels->expects(self::once())->method('lockOwned')->with(7, 'owner')->willReturn($personal);
		$this->personalLabels->expects(self::once())->method('update')->with($personal)->willReturn($personal);
		$this->labels->expects(self::once())->method('findByPersonalLabel')->with(7)->willReturn([$editable, $readOnly]);
		$this->permissions->expects(self::exactly(2))->method('checkPermission')->willReturnCallback(
			static function ($mapper, int $boardId): bool {
				if ($boardId === 20) {
					throw new NoPermissionException('Permission denied');
				}
				return true;
			},
		);
		$board = new Board();
		$board->setArchived(false);
		$this->boards->expects(self::once())->method('find')->with(10, false)->willReturn($board);
		$this->labels->expects(self::once())->method('updateProjection')->with($editable, $personal)->willReturn(true);
		$this->labels->expects(self::once())->method('detachProjections')->with(7, 22);
		$this->labels->expects(self::never())->method('delete');
		$this->connection->expects(self::once())->method('commit');
		$this->changes->expects(self::once())->method('boardChanged')->with(10);

		$updated = $this->service->update(7, 'Updated', '0011aa');
		self::assertSame('Updated', $updated->getTitle());
	}

	public function testDeletingPersonalTagKeepsBoardTagsAndAssignments(): void {
		$personal = $this->personalLabel();
		$this->personalLabels->expects(self::once())->method('lockOwned')->with(7, 'owner')->willReturn($personal);
		$this->personalLabels->expects(self::once())->method('delete')->with($personal)->willReturn($personal);
		$this->labels->expects(self::once())->method('detachProjections')->with(7);
		$this->labels->expects(self::never())->method('delete');
		$this->connection->expects(self::once())->method('commit');

		$this->service->delete(7);
	}

	private function personalLabel(): PersonalLabel {
		$label = new PersonalLabel();
		$label->setId(7);
		$label->setOwner('owner');
		$label->setTitle('Personal');
		$label->setColor('f3f3f3');
		return $label;
	}

	private function projection(int $id, int $boardId, int $personalLabelId): Label {
		$label = new Label();
		$label->setId($id);
		$label->setBoardId($boardId);
		$label->setPersonalLabelId($personalLabelId);
		return $label;
	}
}
