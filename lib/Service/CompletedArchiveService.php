<?php

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Deck\Service;

use OCA\Deck\BadRequestException;
use OCA\Deck\Cron\AutoArchive;
use OCA\Deck\Db\Acl;
use OCA\Deck\Db\Board;
use OCA\Deck\Db\BoardMapper;
use OCA\Deck\Db\CardMapper;
use OCA\Deck\Db\Stack;
use OCA\Deck\Db\StackMapper;
use OCA\Deck\NoPermissionException;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\BackgroundJob\IJobList;
use OCP\Config\IUserConfig;
use Psr\Log\LoggerInterface;

/** @psalm-import-type Rule from AutoArchivePolicy */
class CompletedArchiveService {
	private const CONFIG_PREFIX = 'autoArchive:';

	public function __construct(
		private IUserConfig $config,
		private IJobList $jobs,
		private BoardMapper $boards,
		private StackMapper $stacks,
		private CardMapper $cards,
		private PermissionService $permissions,
		private CardService $cardService,
		private LoggerInterface $logger,
	) {
	}

	/** @return array{cardIds: int[], failed: int} */
	public function archive(string $userId, string $scope, int $id): array {
		if (!in_array($scope, ['user', 'board', 'stack'], true)) {
			throw new BadRequestException('Invalid completed-card archive scope');
		}
		$target = $this->getTarget($userId, $scope, $id);
		$boards = $target['boardId'] === null ? $this->editableBoards($userId) : [$target['boardId']];
		$archived = [];
		$failed = 0;
		foreach ($boards as $boardId) {
			foreach ($this->cards->findCompletedForArchive($boardId, $target['stackId']) as $card) {
				try {
					if ($this->cardService->archiveCompleted($card, $boardId, $userId)) {
						$archived[] = $card->getId();
					}
				} catch (\Exception $e) {
					$failed++;
					$this->logFailure($card->getId(), $e);
				}
			}
		}

		return ['cardIds' => $archived, 'failed' => $failed];
	}

	public function runForUser(string $userId, int $now): void {
		$rules = $this->readRules($userId);
		$enabled = array_filter($rules, static fn (array $rule): bool => $rule['mode'] === 'after');
		if ($enabled === []) {
			return;
		}

		$minimumHours = min(array_column($enabled, 'delayHours'));
		$latestEligible = (new \DateTime('@' . ($now - $minimumHours * 3600)))->setTimezone(new \DateTimeZone('UTC'));
		foreach ($this->editableBoards($userId) as $boardId) {
			foreach ($this->cards->findCompletedForArchive($boardId, null, $latestEligible) as $card) {
				$rule = AutoArchivePolicy::effective($rules, $boardId, $card->getStackId(), $card->getId());
				$done = $card->getDone();
				if ($done === null || !AutoArchivePolicy::isDue($rule, $done->getTimestamp(), $now)) {
					continue;
				}

				try {
					$this->cardService->archiveCompleted($card, $boardId, $userId);
				} catch (\Exception $e) {
					$this->logFailure($card->getId(), $e);
				}
			}
		}
	}

	public function listRules(string $userId): array {
		$rules = $this->readRules($userId);
		$overrides = [];
		foreach ($rules as $key => $rule) {
			[$scope, $id] = explode(':', $key);
			if ($scope === 'user') {
				continue;
			}
			try {
				$target = $this->getTarget($userId, $scope, (int)$id);
			} catch (DoesNotExistException|NoPermissionException) {
				continue;
			}
			$overrides[] = [
				'scope' => $scope,
				'id' => (int)$id,
				'title' => $target['title'],
				'boardTitle' => $target['boardTitle'],
				'stackTitle' => $target['stackTitle'],
				'rule' => $rule,
			];
		}

		return [
			'user' => $rules['user:0'] ?? ['mode' => 'off', 'delayHours' => null],
			'hasUserRule' => isset($rules['user:0']),
			'overrides' => $overrides,
		];
	}

	public function getRule(string $userId, string $scope, int $id): array {
		$target = $this->getTarget($userId, $scope, $id);
		$rules = $this->readRules($userId);
		return [
			'title' => $target['title'],
			'configured' => isset($rules[$scope . ':' . $id]),
			'rule' => $rules[$scope . ':' . $id] ?? [
				'mode' => $scope === 'user' ? 'off' : 'inherit',
				'delayHours' => null,
			],
			'effective' => AutoArchivePolicy::effective($rules, $target['boardId'], $target['stackId'], $target['cardId']),
		];
	}

	public function setRule(string $userId, string $scope, int $id, string $mode, ?int $delayHours): array {
		$this->getTarget($userId, $scope, $id);
		$rule = AutoArchivePolicy::validate($scope, $mode, $delayHours);
		$key = self::CONFIG_PREFIX . $scope . ':' . $id;
		if ($rule === null) {
			$this->config->deleteUserConfig($userId, 'deck', $key);
		} else {
			if ($mode === 'after') {
				$this->jobs->add(AutoArchive::class, ['userId' => $userId]);
			}
			$this->config->setValueArray($userId, 'deck', $key, $rule);
		}

		return $this->getRule($userId, $scope, $id);
	}

	public function deleteRule(string $userId, string $scope, int $id): array {
		$this->getTarget($userId, $scope, $id);
		$this->config->deleteUserConfig($userId, 'deck', self::CONFIG_PREFIX . $scope . ':' . $id);
		return $this->getRule($userId, $scope, $id);
	}

	/** @return list<array{id: int, title: string, archived?: bool}> */
	public function listTargets(string $userId, string $scope, int $id, string $query = ''): array {
		if ($scope === 'stack') {
			$this->getTarget($userId, 'board', $id);
			$stacks = $this->stacks->findAll($id);
			usort($stacks, static fn (Stack $left, Stack $right): int => $left->getOrder() <=> $right->getOrder());
			return array_map(static fn (Stack $stack): array => [
				'id' => $stack->getId(),
				'title' => $stack->getTitle(),
			], $stacks);
		}

		if ($scope === 'card') {
			$this->getTarget($userId, 'stack', $id);
			return $this->cards->findArchiveRuleTargets($id, mb_substr(trim($query), 0, 255));
		}

		throw new BadRequestException('Invalid automatic archive target scope');
	}

	/** @return array<string, Rule> */
	private function readRules(string $userId): array {
		$keys = $this->config->getKeys($userId, 'deck');
		$rules = [];
		foreach ($keys as $key) {
			if (preg_match('/^autoArchive:(user:0|(?:board|stack|card):[1-9][0-9]*)$/D', $key, $matches) !== 1) {
				continue;
			}

			$value = $this->config->getValueArray($userId, 'deck', $key);
			if (($value['mode'] ?? null) === 'off') {
				$rules[$matches[1]] = ['mode' => 'off', 'delayHours' => null];
			} elseif (($value['mode'] ?? null) === 'after'
				&& is_int($value['delayHours'] ?? null)
				&& $value['delayHours'] >= 1
				&& $value['delayHours'] <= AutoArchivePolicy::MAX_DELAY_HOURS) {
				$rules[$matches[1]] = ['mode' => 'after', 'delayHours' => $value['delayHours']];
			}
		}

		return $rules;
	}

	/** @return int[] */
	private function editableBoards(string $userId): array {
		$allowed = [];
		foreach ($this->boards->findAllForUser($userId, null, false) as $board) {
			if ($this->canEdit($board, $userId)) {
				$allowed[] = $board->getId();
			}
		}
		return $allowed;
	}

	private function canEdit(Board $board, string $userId): bool {
		return $board->getDeletedAt() === 0
			&& !$board->getArchived()
			&& $board->getExternalId() === null
			&& $this->permissions->getPermissions($board->getId(), $userId)[Acl::PERMISSION_EDIT];
	}

	/** @return array{boardId: ?int, stackId: ?int, cardId: ?int, title: string, boardTitle: ?string, stackTitle: ?string} */
	private function getTarget(string $userId, string $scope, int $id): array {
		if ($scope === 'user' && $id === 0) {
			return ['boardId' => null, 'stackId' => null, 'cardId' => null, 'title' => '', 'boardTitle' => null, 'stackTitle' => null];
		}
		if ($id <= 0 || !in_array($scope, ['board', 'stack', 'card'], true)) {
			throw new BadRequestException('Invalid automatic archive scope');
		}

		$card = $scope === 'card' ? $this->cards->find($id, false) : null;
		$stack = $scope !== 'board' ? $this->stacks->find($card?->getStackId() ?? $id) : null;
		$board = $this->boards->find($stack?->getBoardId() ?? $id);
		if ($card?->getDeletedAt() > 0 || $stack?->getDeletedAt() > 0 || !$this->canEdit($board, $userId)) {
			throw new NoPermissionException('Permission denied');
		}

		return [
			'boardId' => $board->getId(),
			'stackId' => $stack?->getId(),
			'cardId' => $card?->getId(),
			'title' => $card?->getTitle() ?? $stack?->getTitle() ?? $board->getTitle(),
			'boardTitle' => $scope !== 'board' ? $board->getTitle() : null,
			'stackTitle' => $scope === 'card' ? $stack?->getTitle() : null,
		];
	}

	private function logFailure(int $cardId, \Exception $exception): void {
		$this->logger->warning('Could not archive completed Deck card {cardId}', [
			'cardId' => $cardId,
			'exception' => $exception,
		]);
	}
}
