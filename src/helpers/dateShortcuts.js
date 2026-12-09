/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { createPeriod, periodUpdate, shiftDay } from './cardPeriod.js'

export const MAX_DATE_SHORTCUTS = 20
export const MAX_SHORTCUT_NAME_LENGTH = 80
export const MAX_SHORTCUT_DAY_OFFSET = 3650

const defaults = [
	{ id: 'laterToday', name: null, start: null, end: { anchor: 'today', days: 0, time: '18:00' } },
	{ id: 'tomorrow', name: null, start: null, end: { anchor: 'today', days: 1, time: '08:00' } },
	{ id: 'thisWeekend', name: null, start: null, end: { anchor: 'saturday', days: 0, time: '08:00' } },
	{ id: 'nextWeek', name: null, start: null, end: { anchor: 'nextMonday', days: 0, time: '08:00' } },
]

/**
 * Old accounts receive the defaults. An explicitly empty list hides every shortcut.
 *
 * @param {object[]|null} value The stored user preference
 */
export function dateShortcutsFor(value) {
	return value ?? defaults
}

/**
 * Use the translated names for stock shortcuts until the user renames them.
 *
 * @param {object} shortcut Date shortcut
 * @param {Function} t Translation function
 */
export function dateShortcutName(shortcut, t) {
	if (shortcut.name !== null) return shortcut.name
	switch (shortcut.id) {
	case 'laterToday':
		return t('deck', 'Later today')
	case 'tomorrow':
		return t('deck', 'Tomorrow')
	case 'thisWeekend':
		return t('deck', 'This weekend')
	case 'nextWeek':
		return t('deck', 'Next week')
	}
}

/**
 * Stock due date shortcuts retain any existing start date.
 *
 * @param {object} shortcut Date shortcut
 * @return {boolean}
 */
export function isDefaultDateShortcut(shortcut) {
	return defaults.some(stock =>
		shortcut.id === stock.id
		&& shortcut.name === null
		&& shortcut.start === null
		&& shortcut.end?.anchor === stock.end.anchor
		&& shortcut.end.days === stock.end.days
		&& shortcut.end.time === stock.end.time)
}

/**
 * Preserve the visibility rules of the unmodified stock shortcuts.
 *
 * @param {object} shortcut Date shortcut
 * @param {Date} now Local reference date
 * @return {boolean}
 */
export function isDateShortcutAvailable(shortcut, now) {
	if (!isDefaultDateShortcut(shortcut)) return true
	switch (shortcut.id) {
	case 'laterToday':
		return now.getHours() < 18
	case 'thisWeekend':
		return now.getDay() !== 0 && now.getDay() !== 6
	default:
		return true
	}
}

/**
 * Offset of a boundary relative to the reference weekday (Sunday is zero).
 *
 * @param {object} boundary Relative date and time
 * @param {number} weekday Day of the week
 * @return {number}
 */
function boundaryOffset(boundary, weekday) {
	const anchorOffsets = {
		today: 0,
		saturday: 6 - weekday,
		nextMonday: 7 - (weekday + 6) % 7,
	}
	return anchorOffsets[boundary.anchor] + boundary.days
}

/**
 * A shortcut needs to produce a valid period regardless of the day it is used.
 *
 * @param {object} shortcut Date shortcut
 * @param {object|null} shortcut.start Relative start date
 * @param {object|null} shortcut.end Relative due date
 * @return {boolean}
 */
export function isDateShortcutOrdered({ start, end }) {
	if (!start || !end) return true
	for (let weekday = 0; weekday < 7; weekday++) {
		const startOffset = boundaryOffset(start, weekday)
		const endOffset = boundaryOffset(end, weekday)
		if (startOffset > endOffset || (startOffset === endOffset && (start.time || '00:00') > (end.time || '23:59'))) {
			return false
		}
	}
	return true
}

/**
 * Compute a shortcut boundary as a local calendar day, separately from its time.
 *
 * @param {object|null} boundary Relative date and time
 * @param {Date} now Local reference date
 * @return {object|null}
 */
export function dateShortcutBoundary(boundary, now) {
	if (!boundary) return null
	const day = createPeriod({ startdate: now }).start.date
	return { date: shiftDay(day, boundaryOffset(boundary, now.getDay())), time: boundary.time }
}

/**
 * Convert one shortcut to the same atomic update as a manually selected period.
 *
 * @param {object} shortcut Date shortcut
 * @param {object} card Current card
 * @param {Date} [now] Local reference date
 * @return {object|null}
 */
export function resolveDateShortcut(shortcut, card, now = new Date()) {
	return periodUpdate({
		start: isDefaultDateShortcut(shortcut) ? createPeriod(card).start : dateShortcutBoundary(shortcut.start, now),
		end: dateShortcutBoundary(shortcut.end, now),
	}, card)
}
