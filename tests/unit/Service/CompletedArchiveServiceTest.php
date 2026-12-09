<?php

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Deck\Service;

use OCA\Deck\Db\Acl;
use OCA\Deck\Db\Board;
use OCA\Deck\Db\BoardMapper;
use OCA\Deck\Db\Card;
use OCA\Deck\Db\CardMapper;
use OCA\Deck\Db\Stack;
use OCA\Deck\Db\StackMapper;
use OCA\Deck\NoPermissionException;
use OCP\BackgroundJob\IJobList;
use OCP\Config\IUserConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

class CompletedArchiveServiceTest extends TestCase {
	private const USER = 'alice';

	private IUserConfig $config;
	private BoardMapper $boards;
	private CardMapper $cards;
	private StackMapper $stacks;
	private CardService $cardService;
	private PermissionService $permissions;
	private CompletedArchiveService $archive;

	protected function setUp(): void {
		parent::setUp();
		$this->config = $this->createMock(IUserConfig::class);
		$this->boards = $this->createMock(BoardMapper::class);
		$this->cards = $this->createMock(CardMapper::class);
		$this->stacks = $this->createMock(StackMapper::class);
		$this->cardService = $this->createMock(CardService::class);
		$this->permissions = $this->createMock(PermissionService::class);
		$this->archive = new CompletedArchiveService(
			$this->config,
			$this->createMock(IJobList::class),
			$this->boards,
			$this->stacks,
			$this->cards,
			$this->permissions,
			$this->cardService,
			new NullLogger(),
		);
	}

	public function testManualAllBoardsArchivesOnlyInEditableLocalBoards(): void {
		$editable = $this->board(1);
		$readOnly = $this->board(2);
		$archived = $this->board(3);
		$archived->setArchived(true);
		$deleted = $this->board(4);
		$deleted->setDeletedAt(100);
		$remote = $this->board(5);
		$remote->setExternalId(123);
		$this->boards->expects(self::once())->method('findAllForUser')
			->with(self::USER, null, false)->willReturn([$editable, $readOnly, $archived, $deleted, $remote]);
		$this->permissions->expects(self::exactly(2))->method('getPermissions')
			->willReturnMap([
				[1, self::USER, false, [Acl::PERMISSION_EDIT => true]],
				[2, self::USER, false, [Acl::PERMISSION_EDIT => false]],
			]);

		$card = $this->card(51, 12, 1700000000);
		$this->cards->expects(self::once())->method('findCompletedForArchive')->with(1, null)->willReturn([$card]);
		$this->cardService->expects(self::once())->method('archiveCompleted')->with($card, 1, self::USER)->willReturn(true);

		self::assertSame(['cardIds' => [51], 'failed' => 0], $this->archive->archive(self::USER, 'user', 0));
	}

	public function testBoardArchiveRejectsReadOnlyUsers(): void {
		$this->boards->method('find')->with(1)->willReturn($this->board(1));
		$this->permissions->method('getPermissions')->with(1, self::USER)->willReturn([Acl::PERMISSION_EDIT => false]);
		$this->cards->expects(self::never())->method('findCompletedForArchive');

		$this->expectException(NoPermissionException::class);
		$this->archive->archive(self::USER, 'board', 1);
	}

	public function testAutomaticArchiveLeavesExistingCardsAloneWithoutOptIn(): void {
		$this->config->method('getKeys')->with(self::USER, 'deck')->willReturn([]);
		$this->boards->expects(self::never())->method('findAllForUser');
		$this->cardService->expects(self::never())->method('archiveCompleted');

		$this->archive->runForUser(self::USER, 1700000000);
	}

	public function testCronUsesEffectiveDelayAndHonorsExplicitlyDisabledCard(): void {
		$now = 1700000000;
		$listRule = 'autoArchive:stack:22';
		$cardRule = 'autoArchive:card:53';
		$blockedCard = 'autoArchive:card:52';
		$this->config->method('getKeys')->willReturn([$listRule, $cardRule, $blockedCard]);
		$this->config->method('getValueArray')->willReturnMap([
			[self::USER, 'deck', $listRule, [], false, ['mode' => 'after', 'delayHours' => 72]],
			[self::USER, 'deck', $cardRule, [], false, ['mode' => 'after', 'delayHours' => 2]],
			[self::USER, 'deck', $blockedCard, [], false, ['mode' => 'off', 'delayHours' => null]],
		]);
		$this->boards->method('findAllForUser')->willReturn([$this->board(4)]);
		$this->permissions->method('getPermissions')->with(4, self::USER)->willReturn([Acl::PERMISSION_EDIT => true]);

		$pending = $this->card(51, 22, $now - 3 * 3600);
		$blocked = $this->card(52, 22, $now - 75 * 3600);
		$eligible = $this->card(53, 22, $now - 3 * 3600);
		$this->cards->expects(self::once())->method('findCompletedForArchive')
			->with(4, null, self::callback(static fn (\DateTime $cutoff): bool => $cutoff->getTimestamp() === $now - 2 * 3600))
			->willReturn([$pending, $blocked, $eligible]);
		$this->cardService->expects(self::once())->method('archiveCompleted')->with($eligible, 4, self::USER)->willReturn(true);

		$this->archive->runForUser(self::USER, $now);
	}

	public function testListTargetsRequireEditPermissionOnTheBoard(): void {
		$this->boards->method('find')->with(1)->willReturn($this->board(1));
		$this->permissions->method('getPermissions')->with(1, self::USER)->willReturn([Acl::PERMISSION_EDIT => false]);
		$this->stacks->expects(self::never())->method('findAll');

		$this->expectException(NoPermissionException::class);
		$this->archive->listTargets(self::USER, 'stack', 1);
	}

	public function testCardTargetsRequireEditPermissionAndReturnOnlyPickerFields(): void {
		$stack = new Stack();
		$stack->setId(22);
		$stack->setBoardId(1);
		$this->stacks->method('find')->with(22)->willReturn($stack);
		$this->boards->method('find')->with(1)->willReturn($this->board(1));
		$this->permissions->method('getPermissions')->with(1, self::USER)->willReturn([Acl::PERMISSION_EDIT => true]);
		$this->cards->expects(self::once())->method('findArchiveRuleTargets')
			->with(22, 'planned')->willReturn([['id' => 51, 'title' => 'Planned', 'archived' => true]]);

		self::assertSame(
			[['id' => 51, 'title' => 'Planned', 'archived' => true]],
			$this->archive->listTargets(self::USER, 'card', 22, ' planned '),
		);
	}

	public function testCardTargetsRejectADeletedList(): void {
		$stack = new Stack();
		$stack->setId(22);
		$stack->setBoardId(1);
		$stack->setDeletedAt(1700000000);
		$this->stacks->method('find')->with(22)->willReturn($stack);
		$this->boards->method('find')->with(1)->willReturn($this->board(1));
		$this->cards->expects(self::never())->method('findArchiveRuleTargets');

		$this->expectException(NoPermissionException::class);
		$this->archive->listTargets(self::USER, 'card', 22);
	}

	public function testGlobalRuleCanBeDeletedWithoutChangingOverrides(): void {
		$this->config->expects(self::once())->method('deleteUserConfig')->with(self::USER, 'deck', 'autoArchive:user:0');
		$this->config->method('getKeys')->with(self::USER, 'deck')->willReturn([]);

		$rule = $this->archive->deleteRule(self::USER, 'user', 0);
		self::assertFalse($rule['configured']);
		self::assertSame(['mode' => 'off', 'delayHours' => null], $rule['rule']);
	}

	private function board(int $id): Board {
		$board = new Board();
		$board->setId($id);
		return $board;
	}

	private function card(int $id, int $stackId, int $completedAt): Card {
		$card = new Card();
		$card->setId($id);
		$card->setStackId($stackId);
		$card->setDone(new \DateTime('@' . $completedAt));
		return $card;
	}
}
