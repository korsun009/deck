<?php

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Deck\Service;

use OCA\Deck\BadRequestException;

/**
 * @psalm-type Boundary = array{anchor: 'today'|'saturday'|'nextMonday', days: int, time: string}
 * @psalm-type Shortcut = array{id: string, name: ?string, start: ?Boundary, end: ?Boundary}
 */
class DateShortcutConfig {
	/** @return list<Shortcut> */
	public static function validate(mixed $value): array {
		if (!is_array($value) || !array_is_list($value) || count($value) > 20) {
			throw new BadRequestException('Expected a list of up to 20 date shortcuts');
		}

		$shortcuts = [];
		$usedIds = [];
		foreach ($value as $item) {
			if (!is_array($item)) {
				throw new BadRequestException('Invalid date shortcut');
			}

			$id = $item['id'] ?? null;
			if (!is_string($id)
				|| (preg_match('/\A(?:laterToday|tomorrow|thisWeekend|nextWeek|custom-[1-9][0-9]?)\z/', $id) !== 1)
				|| isset($usedIds[$id])
				|| !array_key_exists('name', $item)
				|| !array_key_exists('start', $item)
				|| !array_key_exists('end', $item)) {
				throw new BadRequestException('Invalid date shortcut');
			}

			$name = $item['name'];
			if ($name === null) {
				if (str_starts_with($id, 'custom-')) {
					throw new BadRequestException('Custom date shortcuts require a name');
				}
			} elseif (!is_string($name) || trim($name) === '' || !mb_check_encoding($name, 'UTF-8') || mb_strlen($name, 'UTF-8') > 80) {
				throw new BadRequestException('Date shortcut names must have between 1 and 80 characters');
			}

			$start = self::validateBoundary($item['start']);
			$end = self::validateBoundary($item['end']);
			if ($start === null && $end === null) {
				throw new BadRequestException('A date shortcut requires at least one boundary');
			}
			if ($start !== null && $end !== null) {
				self::validateOrder($start, $end);
			}

			$usedIds[$id] = true;
			$shortcuts[] = ['id' => $id, 'name' => $name, 'start' => $start, 'end' => $end];
		}

		return $shortcuts;
	}

	/** @return Boundary|null */
	private static function validateBoundary(mixed $boundary): ?array {
		if ($boundary === null) {
			return null;
		}
		if (!is_array($boundary)) {
			throw new BadRequestException('Invalid date shortcut boundary');
		}

		$anchor = $boundary['anchor'] ?? null;
		$days = $boundary['days'] ?? null;
		$time = $boundary['time'] ?? null;
		if (!in_array($anchor, ['today', 'saturday', 'nextMonday'], true)
			|| !is_int($days) || $days < 0 || $days > 3650
			|| !is_string($time) || ($time !== '' && preg_match('/\A(?:[01][0-9]|2[0-3]):[0-5][0-9]\z/', $time) !== 1)) {
			throw new BadRequestException('Invalid relative date or time');
		}

		return ['anchor' => $anchor, 'days' => $days, 'time' => $time];
	}

	/**
	 * @param Boundary $start
	 * @param Boundary $end
	 */
	private static function validateOrder(array $start, array $end): void {
		for ($weekday = 0; $weekday < 7; $weekday++) {
			$startOffset = self::offset($start, $weekday);
			$endOffset = self::offset($end, $weekday);
			if ($startOffset > $endOffset || ($startOffset === $endOffset && ($start['time'] ?: '00:00') > ($end['time'] ?: '23:59'))) {
				throw new BadRequestException('The date shortcut start may not be after its due date');
			}
		}
	}

	/** @param Boundary $boundary */
	private static function offset(array $boundary, int $weekday): int {
		return $boundary['days'] + match ($boundary['anchor']) {
			'today' => 0,
			'saturday' => (6 - $weekday + 7) % 7,
			'nextMonday' => 7 - ($weekday + 6) % 7,
		};
	}
}
