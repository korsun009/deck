<?php

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Deck\Service;

use OCA\Deck\BadRequestException;
use PHPUnit\Framework\TestCase;

class AutoArchivePolicyTest extends TestCase {
	public function testDefaultIsOffAndTheMostSpecificRuleWins(): void {
		$default = ['mode' => 'off', 'delayHours' => null, 'scope' => 'default'];
		self::assertSame($default, AutoArchivePolicy::effective([]));

		$rules = [
			'user:0' => ['mode' => 'after', 'delayHours' => 72],
			'board:4' => ['mode' => 'off', 'delayHours' => null],
			'stack:8' => ['mode' => 'after', 'delayHours' => 24],
			'card:17' => ['mode' => 'after', 'delayHours' => 2],
		];
		self::assertSame(['mode' => 'after', 'delayHours' => 72, 'scope' => 'user'], AutoArchivePolicy::effective($rules, 5, 9, 18));
		self::assertSame(['mode' => 'off', 'delayHours' => null, 'scope' => 'board'], AutoArchivePolicy::effective($rules, 4, 9, 18));
		self::assertSame(['mode' => 'after', 'delayHours' => 24, 'scope' => 'stack'], AutoArchivePolicy::effective($rules, 4, 8, 18));
		self::assertSame(['mode' => 'after', 'delayHours' => 2, 'scope' => 'card'], AutoArchivePolicy::effective($rules, 4, 8, 17));
	}

	public function testDelayStartsWhenTheCardIsCompleted(): void {
		$rule = ['mode' => 'after', 'delayHours' => 2, 'scope' => 'card'];
		$completedAt = 1700000000;
		self::assertFalse(AutoArchivePolicy::isDue($rule, $completedAt, $completedAt + 7199));
		self::assertTrue(AutoArchivePolicy::isDue($rule, $completedAt, $completedAt + 7200));
		self::assertFalse(AutoArchivePolicy::isDue(['mode' => 'off', 'delayHours' => null, 'scope' => 'card'], $completedAt, $completedAt + 7200));
	}

	public function testEnabledRuleRequiresAValidDelay(): void {
		$this->expectException(BadRequestException::class);
		AutoArchivePolicy::validate('card', 'after', 0);
	}

	public function testUserDefaultCannotInherit(): void {
		$this->expectException(BadRequestException::class);
		AutoArchivePolicy::validate('user', 'inherit', null);
	}
}
