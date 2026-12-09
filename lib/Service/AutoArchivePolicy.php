<?php

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Deck\Service;

use OCA\Deck\BadRequestException;

/**
 * @psalm-type Rule = array{mode: 'off'|'after', delayHours: ?int}
 * @psalm-type EffectiveRule = array{mode: 'off'|'after', delayHours: ?int, scope: string}
 */
class AutoArchivePolicy {
	public const MAX_DELAY_HOURS = 87600;

	/** @return Rule|null Null removes the override so the parent rule applies. */
	public static function validate(string $scope, string $mode, ?int $delayHours): ?array {
		return match ($mode) {
			'inherit' => $scope !== 'user' ? null : throw new BadRequestException('The user rule cannot inherit'),
			'off' => ['mode' => 'off', 'delayHours' => null],
			'after' => $delayHours !== null && $delayHours >= 1 && $delayHours <= self::MAX_DELAY_HOURS
				? ['mode' => 'after', 'delayHours' => $delayHours]
				: throw new BadRequestException('The archive delay must be between 1 and 87600 hours'),
			default => throw new BadRequestException('Invalid automatic archive rule'),
		};
	}

	/**
	 * @param array<string, Rule> $rules
	 * @return EffectiveRule
	 */
	public static function effective(array $rules, ?int $boardId = null, ?int $stackId = null, ?int $cardId = null): array {
		foreach (['card' => $cardId, 'stack' => $stackId, 'board' => $boardId, 'user' => 0] as $scope => $id) {
			if ($id !== null && isset($rules[$scope . ':' . $id])) {
				return $rules[$scope . ':' . $id] + ['scope' => $scope];
			}
		}

		return ['mode' => 'off', 'delayHours' => null, 'scope' => 'default'];
	}

	/** @param EffectiveRule $rule */
	public static function isDue(array $rule, int $completedAt, int $now): bool {
		return $rule['mode'] === 'after' && $now - $completedAt >= $rule['delayHours'] * 3600;
	}
}
