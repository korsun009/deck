<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Deck\Db;

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/** @template-extends DeckMapper<PersonalLabel> */
class PersonalLabelMapper extends DeckMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'deck_personal_labels', PersonalLabel::class);
	}

	/** @return PersonalLabel[] */
	public function findByOwner(string $owner): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('owner', $qb->createNamedParameter($owner)))
			->orderBy('title');
		return $this->findEntities($qb);
	}

	/**
	 * Serialize edits, deletions and projection creation for this personal label.
	 * The no-op write acquires a lock within the caller's transaction on
	 * every supported database, including SQLite.
	 */
	public function lockOwned(int $id, string $owner): PersonalLabel {
		$qb = $this->db->getQueryBuilder();
		$qb->update($this->getTableName())
			->set('owner', $qb->createNamedParameter($owner))
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('owner', $qb->createNamedParameter($owner)));
		$qb->executeStatement();

		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('owner', $qb->createNamedParameter($owner)));
		return $this->findEntity($qb);
	}
}
