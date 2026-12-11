<?php

/**
 * SPDX-FileCopyrightText: 2016 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Deck\Db;

/**
 * @method string getTitle()
 * @method void setTitle(string $title)
 * @method string getColor()
 * @method void setColor(string $color)
 * @method int getBoardId()
 * @method void setBoardId(int $boardId)
 * @method ?int getStackId()
 * @method void setStackId(?int $stackId)
 * @method int getCardId()
 * @method void setCardId(int $cardId)
 * @method ?int getPersonalLabelId()
 * @method void setPersonalLabelId(?int $personalLabelId)
 * @method int getLastModified()
 * @method void setLastModified(int $lastModified)
 */
class Label extends RelationalEntity {
	protected $title;
	protected $color;
	protected $boardId;
	protected $stackId;
	protected $cardId;
	protected $lastModified;
	protected $personalLabelId;

	public function __construct() {
		$this->addType('id', 'integer');
		$this->addType('boardId', 'integer');
		$this->addType('stackId', 'integer');
		$this->addRelation('stackId');
		$this->addType('cardId', 'integer');
		$this->addType('lastModified', 'integer');
		$this->addType('personalLabelId', 'integer');
	}

	public function jsonSerialize(): array {
		$data = parent::jsonSerialize();
		unset($data['personalLabelId']);
		if ($this->getStackId() === null) {
			unset($data['stackId']);
		}
		return $data;
	}

	public function getETag(): string {
		return md5((string)$this->getLastModified());
	}
}
