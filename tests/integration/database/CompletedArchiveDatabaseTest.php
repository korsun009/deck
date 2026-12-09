<?php

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

use OCA\Deck\Db\Board;
use OCA\Deck\Db\BoardMapper;
use OCA\Deck\Db\Card;
use OCA\Deck\Db\CardMapper;
use OCA\Deck\Db\Stack;
use OCA\Deck\Db\StackMapper;
use OCP\IDBConnection;
use OCP\Server;

/** @group DB */
class CompletedArchiveDatabaseTest extends \Test\TestCase {
	private CardMapper $cards;
	private int $boardId;
	private int $stackId;

	protected function setUp(): void {
		parent::setUp();
		Server::get(IDBConnection::class)->beginTransaction();

		$board = new Board();
		$board->setTitle('Archive database test');
		$board->setOwner('archive-test');
		$board->setColor('000000');
		$this->boardId = Server::get(BoardMapper::class)->insert($board)->getId();

		$stack = new Stack();
		$stack->setBoardId($this->boardId);
		$stack->setTitle('Cards');
		$stack->setOrder(0);
		$this->stackId = Server::get(StackMapper::class)->insert($stack)->getId();
		$this->cards = Server::get(CardMapper::class);
	}

	protected function tearDown(): void {
		try {
			Server::get(IDBConnection::class)->rollBack();
		} finally {
			parent::tearDown();
		}
	}

	public function testOnlyActiveCompletedCardsAreSelectedAndCompletionDateIsPreserved(): void {
		$finishedAt = new \DateTime('2026-01-05 13:15:00 UTC');
		$eligible = $this->createCard($finishedAt);
		$this->createCard(null);
		$this->createCard($finishedAt, archived: true);
		$this->createCard($finishedAt, deleted: true);
		$this->createCard(new \DateTime('2026-01-05 14:15:00 UTC'));

		$matches = iterator_to_array($this->cards->findCompletedForArchive($this->boardId, $this->stackId, $finishedAt));
		self::assertSame([$eligible->getId()], array_map(static fn (Card $card): int => $card->getId(), $matches));
		$staleCopy = clone $matches[0];
		self::assertTrue($this->cards->archiveIfStillCompleted($matches[0], $this->boardId));
		self::assertFalse($this->cards->archiveIfStillCompleted($staleCopy, $this->boardId));

		$actual = $this->cards->find($eligible->getId(), false);
		self::assertTrue($actual->getArchived());
		self::assertSame($finishedAt->getTimestamp(), $actual->getDone()?->getTimestamp());
	}

	public function testCardReopenedAfterSelectionDoesNotGetArchived(): void {
		$finished = $this->createCard(new \DateTime('2026-01-05 13:15:00 UTC'));
		$staleCopy = clone $finished;
		$finished->setDone(null);
		$this->cards->update($finished);

		self::assertFalse($this->cards->archiveIfStillCompleted($staleCopy, $this->boardId));
		self::assertFalse($this->cards->find($finished->getId(), false)->getArchived());
	}

	public function testRulePickerFindsArchivedCardsByTitleAndIdAndSkipsDeletedCards(): void {
		$archived = $this->createCard(null, archived: true);
		$deleted = $this->createCard(null, deleted: true);

		$matches = $this->cards->findArchiveRuleTargets($this->stackId, 'candidate');
		self::assertSame([['id' => $archived->getId(), 'title' => 'Archive candidate', 'archived' => true]], $matches);
		self::assertSame($matches, $this->cards->findArchiveRuleTargets($this->stackId, '#' . $archived->getId()));
		self::assertSame([], $this->cards->findArchiveRuleTargets($this->stackId, '#' . $deleted->getId()));
	}

	private function createCard(?\DateTime $done, bool $archived = false, bool $deleted = false): Card {
		$card = new Card();
		$card->setStackId($this->stackId);
		$card->setTitle('Archive candidate');
		$card->setType('plain');
		$card->setOwner('archive-test');
		$card->setDescription('');
		$card->setOrder(0);
		$card->setDone($done);
		$card->setArchived($archived);
		$card->setDeletedAt($deleted ? time() : 0);
		return $this->cards->insert($card);
	}
}
