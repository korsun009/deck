/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

const minuteMillis = 60 * 1000
const dayMillis = 24 * 60 * minuteMillis

/**
 * @param {string|null} timestamp card date
 * @return {Date|null}
 */
function validDate(timestamp) {
	if (!timestamp) return null
	const date = new Date(timestamp)
	return Number.isNaN(date.getTime()) ? null : date
}

/**
 * Pick the upcoming boundary for the countdown while keeping both endpoints
 * available for the display. Start-only cards do not have an overdue state.
 *
 * @param {object} card card dates
 * @param {Date} now current time
 * @return {object}
 */
export function cardSchedule(card, now) {
	const done = validDate(card?.done)
	const start = validDate(card?.startdate)
	const due = validDate(card?.duedate)
	if (done) return { state: 'Done', start, due, target: done, boundary: 'done' }

	if (start && (!due || (start <= due && now < start))) {
		const remaining = start - now
		const state = remaining > 0 && remaining < dayMillis ? 'StartSoon' : 'Start'
		return { state, start, due, target: start, boundary: 'start' }
	}
	if (!due) return { state: 'Future', start, due, target: null, boundary: null }

	const remaining = due - now
	let state = 'Future'
	if (remaining < 0) {
		state = 'Overdue'
	} else if (remaining < dayMillis) {
		state = 'Now'
	} else if (remaining < 2 * dayMillis) {
		state = 'Next'
	}
	return { state, start, due, target: due, boundary: 'due' }
}

/**
 * Format elapsed duration with day, hour and minute precision.
 *
 * @param {Date} start start date
 * @param {Date} end end date
 * @param {string} locale canonical formatting locale
 * @return {string}
 */
export function formatCardDuration(start, end, locale) {
	if (end < start) return ''
	return formatMinutes(Math.floor((end - start) / minuteMillis), locale)
}

/**
 * Show both hours and minutes in a countdown shorter than a day.
 *
 * @param {Date} target Schedule boundary
 * @param {Date} now Current time
 * @param {string} locale Canonical formatting locale
 * @return {string|null}
 */
export function nearCardCountdown(target, now, locale) {
	const remaining = target - now
	const elapsed = Math.abs(remaining)
	if (elapsed < minuteMillis || elapsed >= dayMillis) return null
	const minutes = remaining > 0 ? Math.ceil(elapsed / minuteMillis) : Math.floor(elapsed / minuteMillis)
	return formatMinutes(minutes, locale)
}

/**
 * @param {number} minutes Duration in whole minutes
 * @param {string} locale Canonical formatting locale
 */
function formatMinutes(minutes, locale) {
	const values = [
		['day', Math.floor(minutes / (24 * 60))],
		['hour', Math.floor(minutes / 60) % 24],
		['minute', minutes % 60],
	]
	return values
		.filter(([unit, count]) => count > 0 || (unit === 'minute' && minutes === 0))
		.map(([unit, count]) => new Intl.NumberFormat(locale, { style: 'unit', unit, unitDisplay: 'short' }).format(count))
		.join(' ')
}
