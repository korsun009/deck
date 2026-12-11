/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from '@jest/globals'
import { cardSchedule, formatCardDuration, nearCardCountdown } from './cardSchedule.js'

const startdate = '2026-12-09T09:30:00Z'
const duedate = '2026-12-09T12:15:00Z'
const start = new Date(startdate)
const due = new Date(duedate)

describe('card schedule', () => {
	it('counts down to the start, then to the deadline for a range', () => {
		const card = { startdate, duedate }
		expect(cardSchedule(card, new Date('2026-12-09T09:15:00Z'))).toEqual({ state: 'StartSoon', start, due, target: start, boundary: 'start' })
		expect(cardSchedule(card, start)).toEqual({ state: 'Now', start, due, target: due, boundary: 'due' })
		expect(cardSchedule(card, new Date('2026-12-09T14:00:00Z')).state).toBe('Overdue')
	})

	it('does not make a start-only card overdue', () => {
		expect(cardSchedule({ startdate }, due)).toEqual({ state: 'Start', start, due: null, target: start, boundary: 'start' })
	})

	it('shows the deadline for a due-only card and ignores malformed dates', () => {
		expect(cardSchedule({ startdate: 'bad-date', duedate }, start)).toEqual({ state: 'Now', start: null, due, target: due, boundary: 'due' })
	})

	it('continues to show the completion time for a done card', () => {
		const done = '2026-12-09T11:00:00Z'
		expect(cardSchedule({ startdate, duedate, done }, due)).toEqual({ state: 'Done', start, due, target: new Date(done), boundary: 'done' })
	})

	it('formats the full duration, including days and leftover minutes', () => {
		expect(formatCardDuration(start, due, 'en-US')).toBe('2 hr 45 min')
		expect(formatCardDuration(start, new Date('2026-12-11T12:15:00Z'), 'en-US')).toBe('2 days 2 hr 45 min')
		expect(formatCardDuration(start, start, 'en-US')).toBe('0 min')
		expect(formatCardDuration(due, start, 'en-US')).toBe('')
	})

	it('keeps hours and remaining minutes in a deadline countdown across midnight', () => {
		const now = new Date('2026-12-11T22:30:00+03:00')
		const deadline = new Date('2026-12-12T00:00:00+03:00')
		expect(nearCardCountdown(deadline, now, 'en-US')).toBe('1 hr 30 min')
		expect(nearCardCountdown(deadline, new Date('2026-12-11T22:30:01+03:00'), 'en-US')).toBe('1 hr 30 min')
		expect(nearCardCountdown(deadline, new Date('2026-12-12T00:30:30+03:00'), 'en-US')).toBe('30 min')
		expect(nearCardCountdown(deadline, deadline, 'en-US')).toBeNull()
	})
})
