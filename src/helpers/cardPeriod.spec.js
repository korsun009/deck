/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from '@jest/globals'
import { calendarDays, createPeriod, normalizeTime, periodPopoverPlacement, periodUpdate, selectDay } from './cardPeriod.js'

const day = '2026-12-09'
const nextDay = '2026-12-10'
const boundary = (date, time = '') => ({ date, time })

describe('card period', () => {
	it('fits the popover on the roomier side of the trigger', () => {
		const trigger = { top: 261, bottom: 295, left: 40, right: 220 }
		expect(periodPopoverPlacement(trigger, 360, 692, false)).toEqual({ placement: 'bottom-start', maxHeight: 379 })
		expect(periodPopoverPlacement({ ...trigger, top: 520, bottom: 554 }, 900, 692, false)).toEqual({ placement: 'top-start', maxHeight: 502 })
		expect(periodPopoverPlacement(trigger, 900, 692, false)).toEqual({ placement: 'end', maxHeight: 674 })
		expect(periodPopoverPlacement(trigger, 900, 692, true)).toEqual({ placement: 'start', maxHeight: 674 })
	})

	it('cycles a single day through start, both, end, and start again', () => {
		const start = { start: boundary(day), end: null }
		const both = { start: boundary(day), end: boundary(day) }
		const end = { start: null, end: boundary(day) }
		expect(selectDay(createPeriod({}), day)).toEqual(start)
		expect(selectDay(start, day)).toEqual(both)
		expect(selectDay(both, day)).toEqual(end)
		expect(selectDay(end, day)).toEqual(start)
	})

	it('builds a range from different dates in either order', () => {
		const range = { start: boundary(day), end: boundary(nextDay) }
		expect(selectDay(selectDay(createPeriod({}), day), nextDay)).toEqual(range)
		expect(selectDay(selectDay(createPeriod({}), nextDay), day)).toEqual(range)
		expect(selectDay({ start: null, end: boundary(nextDay) }, day)).toEqual(range)
	})

	it('updates the chosen boundary while preserving typed times and the other boundary', () => {
		const initial = { start: boundary(day, '08:30'), end: boundary(nextDay, '18:00') }
		expect(selectDay(initial, '2026-12-08', 'start')).toEqual({
			start: boundary('2026-12-08', '08:30'),
			end: boundary(nextDay, '18:00'),
		})
	})

	it.each([
		['9', '09:00'],
		['930', '09:30'],
		['9:5', '09:05'],
		['0045', '00:45'],
		['24:00', null],
		['09:60', null],
		['09:', null],
	])('normalizes keyboard time %s', (input, expected) => {
		expect(normalizeTime(input)).toBe(expected)
	})

	it('serializes date-only boundaries as local start and end of day', () => {
		const result = periodUpdate({ start: boundary(day), end: boundary(day) }, {})
		expect(result).toEqual({
			startdate: new Date(2026, 11, 9, 0, 0).toISOString(),
			duedate: new Date(2026, 11, 9, 23, 59).toISOString(),
		})
		expect(createPeriod(result)).toEqual({ start: boundary(day), end: boundary(day) })
		expect(periodUpdate(createPeriod(result), result)).toBeNull()
	})

	it('preserves the full stored timestamp of a boundary that was left alone', () => {
		const startdate = new Date(2026, 11, 9, 8, 30, 43).toISOString()
		const card = { startdate }
		const draft = createPeriod(card)
		expect(periodUpdate({ ...draft, end: boundary(nextDay, '13:45') }, card)).toEqual({
			startdate,
			duedate: new Date(2026, 11, 10, 13, 45).toISOString(),
		})
		expect(periodUpdate(draft, card)).toBeNull()
		expect(periodUpdate({ start: null, end: null }, card)).toEqual({ startdate: null, duedate: null })
	})

	it('clears only time while keeping both selected dates', () => {
		const startdate = new Date(2026, 11, 9, 8, 30).toISOString()
		const duedate = new Date(2026, 11, 10, 13, 45).toISOString()
		const card = { startdate, duedate }
		const draft = createPeriod(card)
		const updated = periodUpdate({ ...draft, start: { ...draft.start, time: '' } }, card)
		expect(updated).toEqual({ startdate: new Date(2026, 11, 9, 0, 0).toISOString(), duedate })
		expect(createPeriod(updated)).toEqual({ start: boundary(day), end: boundary(nextDay, '13:45') })
	})

	it('rejects invalid time and reversed ranges', () => {
		expect(() => periodUpdate({ start: boundary(day, '30:00'), end: null }, {})).toThrow('time')
		expect(() => periodUpdate({ start: boundary(day, '18:00'), end: boundary(day, '09:00') }, {})).toThrow('range')
	})

	it('keeps six weeks for both Sunday-first and Monday-first calendars', () => {
		const sunday = calendarDays('2026-12', 0)
		const monday = calendarDays('2026-12', 1)
		expect(sunday).toHaveLength(42)
		expect(monday).toHaveLength(42)
		expect(sunday[0]).toBe('2026-11-29')
		expect(monday[0]).toBe('2026-11-30')
		expect(monday[41]).toBe('2027-01-10')
	})
})
