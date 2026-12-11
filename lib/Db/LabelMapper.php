<?php

/**
 * SPDX-FileCopyrightText: 2016 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Deck\Db;

use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\Entity;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/** @template-extends DeckMapper<Label> */
class LabelMapper extends DeckMapper implements IPermissionMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'deck_labels', Label::class);
	}

	private function selectWithScope(): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		return $qb->select('l.*', 'ls.stack_id')
			->from($this->getTableName(), 'l')
			->leftJoin('l', 'deck_label_scopes', 'ls', 'l.id = ls.label_id');
	}

	public function find(int $id): Entity {
		$qb = $this->selectWithScope();
		$qb->where($qb->expr()->eq('l.id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
		return $this->findEntity($qb);
	}

	/**
	 * @return Label[]
	 * @throws \OCP\DB\Exception
	 */
	public function findAll(int $boardId, ?int $limit = null, int $offset = 0): array {
		$qb = $this->selectWithScope();
		$qb->where($qb->expr()->eq('l.board_id', $qb->createNamedParameter($boardId, IQueryBuilder::PARAM_INT)))
			->setMaxResults($limit)
			->setFirstResult($offset);
		return $this->findEntities($qb);
	}

	/**
	 * Check if a label with the given title already exists in the same scope.
	 * Pass $excludeId to skip a specific label (used during updates).
	 *
	 * @throws \OCP\DB\Exception
	 */
	public function existsByBoardIdAndTitle(int $boardId, string $title, ?int $excludeId = null, ?int $stackId = null): bool {
		$qb = $this->selectWithScope();
		$qb->select('l.id')
			->where($qb->expr()->eq('l.board_id', $qb->createNamedParameter($boardId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('l.title', $qb->createNamedParameter($title, IQueryBuilder::PARAM_STR)))
			->setMaxResults(1);
		$qb->andWhere($stackId === null
			? $qb->expr()->isNull('ls.stack_id')
			: $qb->expr()->eq('ls.stack_id', $qb->createNamedParameter($stackId, IQueryBuilder::PARAM_INT)));

		if ($excludeId !== null) {
			$qb->andWhere($qb->expr()->neq('l.id', $qb->createNamedParameter($excludeId, IQueryBuilder::PARAM_INT)));
		}

		$cursor = $qb->executeQuery();
		$exists = $cursor->fetch() !== false;
		$cursor->closeCursor();
		return $exists;
	}

	/** @return Label[] */
	public function findByPersonalLabel(int $personalLabelId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('personal_label_id', $qb->createNamedParameter($personalLabelId, IQueryBuilder::PARAM_INT)))
			->orderBy('board_id');
		return $this->findEntities($qb);
	}

	/**
	 * A local edit can detach a projection while the personal label is being
	 * edited. Update only rows still attached to this personal label.
	 */
	public function updateProjection(Label $projection, PersonalLabel $personalLabel): bool {
		$qb = $this->db->getQueryBuilder();
		$qb->update($this->getTableName())
			->set('title', $qb->createNamedParameter($personalLabel->getTitle()))
			->set('color', $qb->createNamedParameter($personalLabel->getColor()))
			->set('last_modified', $qb->createNamedParameter(time(), IQueryBuilder::PARAM_INT))
			->where($qb->expr()->eq('id', $qb->createNamedParameter($projection->getId(), IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('personal_label_id', $qb->createNamedParameter($personalLabel->getId(), IQueryBuilder::PARAM_INT)));
		return $qb->executeStatement() > 0;
	}

	public function detachProjections(int $personalLabelId, ?int $labelId = null): void {
		$qb = $this->db->getQueryBuilder();
		$qb->update($this->getTableName())
			->set('personal_label_id', $qb->createNamedParameter(null, IQueryBuilder::PARAM_NULL))
			->where($qb->expr()->eq('personal_label_id', $qb->createNamedParameter($personalLabelId, IQueryBuilder::PARAM_INT)));
		if ($labelId !== null) {
			$qb->andWhere($qb->expr()->eq('id', $qb->createNamedParameter($labelId, IQueryBuilder::PARAM_INT)));
		}
		$qb->executeStatement();
	}

	public function delete(Entity $entity): Entity {
		return $this->transaction(function () use ($entity): Entity {
			$qb = $this->db->getQueryBuilder();
			$qb->delete('deck_label_scopes')
				->where($qb->expr()->eq('label_id', $qb->createNamedParameter($entity->getId(), IQueryBuilder::PARAM_INT)))
				->executeStatement();
			$this->deleteLabelAssignments($entity->getId());
			return parent::delete($entity);
		});
	}

	/**
	 * @return Label[]
	 * @throws \OCP\DB\Exception
	 */
	public function findAssignedLabelsForCard(int $cardId, ?int $limit = null, int $offset = 0): array {
		$qb = $this->selectWithScope();
		$qb->addSelect('al.card_id')
			->innerJoin('l', 'deck_assigned_labels', 'al', 'l.id = al.label_id')
			->innerJoin('al', 'deck_cards', 'c', 'al.card_id = c.id')
			->where($qb->expr()->eq('al.card_id', $qb->createNamedParameter($cardId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->orX($qb->expr()->isNull('ls.stack_id'), $qb->expr()->eq('ls.stack_id', 'c.stack_id')))
			->orderBy('l.id')
			->setMaxResults($limit)
			->setFirstResult($offset);

		return $this->findEntities($qb);
	}

	public function findAssignedLabelsForCards(array $cardIds, ?int $limit = null, int $offset = 0): array {
		$qb = $this->selectWithScope();
		$qb->addSelect('al.card_id')
			->innerJoin('l', 'deck_assigned_labels', 'al', 'l.id = al.label_id')
			->innerJoin('al', 'deck_cards', 'c', 'al.card_id = c.id')
			->where($qb->expr()->in('al.card_id', $qb->createNamedParameter($cardIds, IQueryBuilder::PARAM_INT_ARRAY)))
			->andWhere($qb->expr()->orX($qb->expr()->isNull('ls.stack_id'), $qb->expr()->eq('ls.stack_id', 'c.stack_id')))
			->orderBy('l.id')
			->setMaxResults($limit)
			->setFirstResult($offset);

		return $this->findEntities($qb);
	}

	/**
	 * @return Label[]
	 * @throws \OCP\DB\Exception
	 */
	public function findAssignedLabelsForBoard(int $boardId, ?int $limit = null, int $offset = 0): array {
		$qb = $this->selectWithScope();
		$qb->select('l.id as id', 'l.title as title', 'l.color as color', 'ls.stack_id')
			->selectAlias('c.id', 'card_id')
			->innerJoin('l', 'deck_assigned_labels', 'al', 'al.label_id = l.id')
			->innerJoin('l', 'deck_cards', 'c', 'al.card_id = c.id')
			->where($qb->expr()->eq('board_id', $qb->createNamedParameter($boardId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->orX($qb->expr()->isNull('ls.stack_id'), $qb->expr()->eq('ls.stack_id', 'c.stack_id')))
			->orderBy('l.id')
			->setMaxResults($limit)
			->setFirstResult($offset);

		return $this->findEntities($qb);
	}

	public function insert(Entity $entity): Entity {
		if (!isset($entity->getUpdatedFields()['lastModified'])) {
			$entity->setLastModified(time());
		}
		$stackId = $entity->getStackId();
		if ($stackId === null) {
			return parent::insert($entity);
		}

		return $this->transaction(function () use ($entity, $stackId): Entity {
			$label = parent::insert($entity);
			$qb = $this->db->getQueryBuilder();
			$qb->insert('deck_label_scopes')
				->values([
					'label_id' => $qb->createNamedParameter($label->getId(), IQueryBuilder::PARAM_INT),
					'stack_id' => $qb->createNamedParameter($stackId, IQueryBuilder::PARAM_INT),
					'title' => $qb->createNamedParameter($label->getTitle()),
				])
				->executeStatement();
			return $label;
		});
	}

	public function update(Entity $entity, bool $updateModified = true): Entity {
		if ($updateModified) {
			$entity->setLastModified(time());
		}
		if ($entity->getStackId() === null || !isset($entity->getUpdatedFields()['title'])) {
			return parent::update($entity);
		}

		return $this->transaction(function () use ($entity): Entity {
			// The scope index enforces title uniqueness across concurrent edits.
			$qb = $this->db->getQueryBuilder();
			$qb->update('deck_label_scopes')
				->set('title', $qb->createNamedParameter($entity->getTitle()))
				->where($qb->expr()->eq('label_id', $qb->createNamedParameter($entity->getId(), IQueryBuilder::PARAM_INT)))
				->executeStatement();
			return parent::update($entity);
		});
	}

	/**
	 * @return array<int, list<Label>>
	 * @throws \OCP\DB\Exception
	 */
	public function getAssignedLabelsForBoard(int $boardId): array {
		$labels = $this->findAssignedLabelsForBoard($boardId);
		$result = [];
		foreach ($labels as $label) {
			if (!array_key_exists($label->getCardId(), $result)) {
				$result[$label->getCardId()] = [];
			}
			$result[$label->getCardId()][] = $label;
		}
		return $result;
	}

	/**
	 * @throws \OCP\DB\Exception
	 */
	public function deleteLabelAssignments(int $labelId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete('deck_assigned_labels')
			->where($qb->expr()->eq('label_id', $qb->createNamedParameter($labelId, IQueryBuilder::PARAM_INT)));
		$qb->executeStatement();
	}

	/**
	 * @throws \OCP\DB\Exception
	 */
	public function deleteLabelAssignmentsForCard(int $cardId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete('deck_assigned_labels')
			->where($qb->expr()->eq('card_id', $qb->createNamedParameter($cardId, IQueryBuilder::PARAM_INT)));
		$qb->executeStatement();
	}

	public function deleteByStack(int $stackId): void {
		$qb = $this->selectWithScope();
		$qb->where($qb->expr()->eq('ls.stack_id', $qb->createNamedParameter($stackId, IQueryBuilder::PARAM_INT)));
		foreach ($this->findEntities($qb) as $label) {
			$this->delete($label);
		}
	}

	/** Lock this scope inside the caller's transaction before assigning the tag. */
	public function lockScope(int $labelId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->update('deck_label_scopes')
			->set('stack_id', 'stack_id')
			->where($qb->expr()->eq('label_id', $qb->createNamedParameter($labelId, IQueryBuilder::PARAM_INT)))
			->executeStatement();
	}

	private function transaction(callable $operation): Entity {
		$this->db->beginTransaction();
		try {
			$entity = $operation();
			$this->db->commit();
			return $entity;
		} catch (\Throwable $e) {
			$this->db->rollBack();
			throw $e;
		}
	}

	/**
	 * @throws \OCP\DB\Exception
	 */
	public function isOwner(string $userId, int $id): bool {
		$qb = $this->db->getQueryBuilder();
		$qb->select('l.id')
			->from($this->getTableName(), 'l')
			->innerJoin('l', 'deck_boards', 'b', 'l.board_id = b.id')
			->where($qb->expr()->eq('l.id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('b.owner', $qb->createNamedParameter($userId, IQueryBuilder::PARAM_STR)));

		return count($qb->executeQuery()->fetchAll()) > 0;
	}

	public function findBoardId(int $id): ?int {
		try {
			$entity = $this->find($id);
			return $entity->getBoardId();
		} catch (DoesNotExistException|MultipleObjectsReturnedException) {
			return null;
		}
	}
}
