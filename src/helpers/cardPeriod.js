/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

const pad = value => String(value).padStart(2, '0')
const START_OF_DAY = '00:00'
const END_OF_DAY = '23:59'

/**
 * Normalize typed time to HH:MM.
 *
 * @param {string} input user input
 * @return {string|null}
 */
export function normalizeTime(input) {
	const parts = /^(?:(\d{1,2})(?::(\d{1,2}))?|(\d{1,2})(\d{2}))$/.exec(input.trim())
	if (!parts) return null

	const hours = Number(parts[1] ?? parts[3])
	const minutes = Number(parts[2] ?? parts[4] ?? 0)
	return hours < 24 && minutes < 60 ? `${pad(hours)}:${pad(minutes)}` : null
}

/**
 * Convert a stored timestamp to the browser's local date and time.
 * @param {string|Date} timestamp stored timestamp
 * @param {string} [dateOnlyTime] time representing a date without a time
 */
function fromTimestamp(timestamp, dateOnlyTime) {
	if (!timestamp) return null

	const value = new Date(timestamp)
	if (Number.isNaN(value.getTime())) return null

	const time = `${pad(value.getHours())}:${pad(value.getMinutes())}`
	return {
		date: `${value.getFullYear()}-${pad(value.getMonth() + 1)}-${pad(value.getDate())}`,
		time: time === dateOnlyTime && value.getSeconds() === 0 && value.getMilliseconds() === 0 ? '' : time,
	}
}

/**
 * Create editable local dates from the timestamps stored on a card.
 *
 * @param {object} card card dates
 */
export function createPeriod(card) {
	return { start: fromTimestamp(card.startdate, START_OF_DAY), end: fromTimestamp(card.duedate, END_OF_DAY) }
}

/**
 * Select a range, cycle the states for one day, or move an explicit boundary.
 *
 * @param {object} period editable dates
 * @param {string} day calendar date
 * @param {'start'|'end'} [boundary] boundary to move explicitly
 */
export function selectDay(period, day, boundary) {
	const { start, end } = period
	const picked = { date: day, time: '' }
	if (boundary) {
		return { ...period, [boundary]: { ...period[boundary], date: day, time: period[boundary]?.time ?? '' } }
	}
	if (start?.date === day && end?.date === day) return { start: null, end }
	if (start && !end) {
		if (start.date > day) return { start: { ...start, date: day }, end: { ...picked, date: start.date } }
		return { start, end: picked }
	}
	if (!start && end && end.date !== day) {
		if (end.date < day) return { start: { ...picked, date: end.date }, end: { ...end, date: day } }
		return { start: picked, end }
	}
	return { start: start?.date === day ? start : picked, end: null }
}

/**
 * Use the original timestamp when its displayed date and time are unchanged.
 * @param boundary
 * @param original
 * @param fallbackTime
 */
function toTimestamp(boundary, original, fallbackTime) {
	if (!boundary) return null

	const typed = boundary.time.trim()
	const time = typed ? normalizeTime(typed) : ''
	if (time === null) throw new RangeError('time')

	const previous = fromTimestamp(original, typed ? undefined : fallbackTime)
	if (previous?.date === boundary.date && previous.time === time) return original

	const value = new Date(`${boundary.date}T${time || fallbackTime}:00`)
	// Browsers coerce a nonexistent local time (for example during a DST jump).
	const local = fromTimestamp(value)
	if (local?.date !== boundary.date || local.time !== (time || fallbackTime)) throw new RangeError('time')
	return value.toISOString()
}

/**
 * Return both timestamps in one update, or null when the user made no change.
 *
 * @param {object} period editable dates
 * @param {object} card initial timestamps
 */
export function periodUpdate(period, card) {
	const { start, end } = period
	const startdate = toTimestamp(start, card.startdate, START_OF_DAY)
	const duedate = toTimestamp(end, card.duedate, END_OF_DAY)
	if (startdate === (card.startdate ?? null) && duedate === (card.duedate ?? null)) return null
	if (startdate && duedate && new Date(startdate) > new Date(duedate)) throw new RangeError('range')
	return { startdate, duedate }
}

/**
 * Shift a calendar date without involving local time or daylight saving.
 *
 * @param {string} day calendar date
 * @param {number} offset days to shift
 * @return {string}
 */
export function shiftDay(day, offset) {
	const date = new Date(`${day}T00:00:00Z`)
	date.setUTCDate(date.getUTCDate() + offset)
	return date.toISOString().slice(0, 10)
}

/**
 * Keep the calendar six weeks tall even when a month fits into fewer rows.
 *
 * @param {string} month calendar month (YYYY-MM)
 * @param {number} firstWeekday first day of week, with Sunday as zero
 * @return {string[]}
 */
export function calendarDays(month, firstWeekday) {
	const first = `${month}-01`
	const offset = (new Date(first).getUTCDay() - firstWeekday + 7) % 7
	return Array.from({ length: 42 }, (_, day) => shiftDay(first, day - offset))
}

/**
 * Keep the picker inside its window, including when Deck is inside Calendar's frame.
 *
 * @param {DOMRect} trigger Date button bounds
 * @param {number} viewportWidth Width of the window containing the picker
 * @param {number} viewportHeight Height of the window containing the picker
 * @param {boolean} rtl Whether inline start is on the right
 */
export function periodPopoverPlacement(trigger, viewportWidth, viewportHeight, rtl) {
	const clearance = 18
	const above = trigger.top
	const below = viewportHeight - trigger.bottom
	const verticalSpace = Math.max(above, below)
	const left = trigger.left
	const right = viewportWidth - trigger.right
	if (verticalSpace < 420 && Math.max(left, right) >= 330 + clearance) {
		return {
			placement: right >= left ? (rtl ? 'start' : 'end') : (rtl ? 'end' : 'start'),
			maxHeight: Math.max(1, Math.floor(viewportHeight - clearance)),
		}
	}
	return {
		placement: above > below ? 'top-start' : 'bottom-start',
		maxHeight: Math.max(1, Math.floor(verticalSpace - clearance)),
	}
}
