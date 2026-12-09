/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from '@jest/globals'
import {
	dateShortcutBoundary,
	dateShortcutsFor,
	isDateShortcutAvailable,
	isDateShortcutOrdered,
	resolveDateShortcut,
} from './dateShortcuts.js'

const now = new Date(2026, 11, 9, 17, 25) // Wednesday
const localTime = (day, hours, minutes = 0) => new Date(2026, 11, day, hours, minutes).toISOString()
const boundary = (days, time = '', anchor = 'today') => ({ anchor, days, time })

describe('date shortcuts', () => {
	it('provides timed defaults and leaves an explicitly empty list empty', () => {
		const defaults = dateShortcutsFor(null)
		expect(defaults.map(preset => preset.id)).toEqual(['laterToday', 'tomorrow', 'thisWeekend', 'nextWeek'])
		expect(defaults.map(preset => resolveDateShortcut(preset, {}, now))).toEqual([
			{ startdate: null, duedate: localTime(9, 18) },
			{ startdate: null, duedate: localTime(10, 8) },
			{ startdate: null, duedate: localTime(12, 8) },
			{ startdate: null, duedate: localTime(14, 8) },
		])
		expect(dateShortcutsFor([])).toEqual([])
	})

	it('uses the upcoming Saturday and the following Monday across a weekend', () => {
		const saturday = new Date(2026, 11, 12, 15)
		const sunday = new Date(2026, 11, 13, 15)
		const monday = new Date(2026, 11, 14, 15)
		expect(dateShortcutBoundary(boundary(0, '08:00', 'saturday'), saturday)).toEqual({ date: '2026-12-12', time: '08:00' })
		expect(dateShortcutBoundary(boundary(0, '', 'saturday'), sunday)).toEqual({ date: '2026-12-19', time: '' })
		expect(dateShortcutBoundary(boundary(0, '', 'nextMonday'), sunday)).toEqual({ date: '2026-12-14', time: '' })
		expect(dateShortcutBoundary(boundary(0, '', 'nextMonday'), monday)).toEqual({ date: '2026-12-21', time: '' })
	})

	it('keeps the stock visibility rules without hiding user-edited presets', () => {
		const [laterToday, , thisWeekend] = dateShortcutsFor(null)
		expect(isDateShortcutAvailable(laterToday, now)).toBe(true)
		expect(isDateShortcutAvailable(laterToday, new Date(2026, 11, 9, 18))).toBe(false)
		expect(isDateShortcutAvailable(thisWeekend, new Date(2026, 11, 12, 9))).toBe(false)
		expect(isDateShortcutAvailable(thisWeekend, new Date(2026, 11, 13, 9))).toBe(false)
		expect(isDateShortcutAvailable({ ...thisWeekend, name: 'My Saturday' }, new Date(2026, 11, 12, 9))).toBe(true)
	})

	it('preserves the start for unchanged defaults and applies edited defaults as configured', () => {
		const preset = dateShortcutsFor(null).find(preset => preset.id === 'tomorrow')
		const card = { startdate: localTime(9, 7), duedate: localTime(9, 17) }
		expect(resolveDateShortcut(preset, card, now)).toEqual({ startdate: card.startdate, duedate: localTime(10, 8) })
		expect(resolveDateShortcut({ ...preset, end: boundary(1, '10:15') }, card, now)).toEqual({
			startdate: null,
			duedate: localTime(10, 10, 15),
		})
	})

	it('applies each custom mode and uses the picker times when omitted', () => {
		const preset = { id: 'custom-1', name: 'Local dates' }
		const card = { startdate: localTime(9, 7), duedate: localTime(9, 17) }
		expect(resolveDateShortcut({ ...preset, start: boundary(1), end: null }, card, now)).toEqual({
			startdate: localTime(10, 0),
			duedate: null,
		})
		expect(resolveDateShortcut({ ...preset, start: null, end: boundary(1) }, card, now)).toEqual({
			startdate: null,
			duedate: localTime(10, 23, 59),
		})
		expect(resolveDateShortcut({ ...preset, start: boundary(1), end: boundary(2, '18:30') }, card, now)).toEqual({
			startdate: localTime(10, 0),
			duedate: localTime(11, 18, 30),
		})
	})

	it('detects an invalid range even if it is valid on some weekdays', () => {
		expect(isDateShortcutOrdered({ start: boundary(0), end: boundary(0) })).toBe(true)
		expect(isDateShortcutOrdered({ start: boundary(0, '10:00'), end: boundary(0, '09:59') })).toBe(false)
		expect(isDateShortcutOrdered({
			start: boundary(0, '', 'saturday'),
			end: boundary(0, '', 'nextMonday'),
		})).toBe(false)
	})
})
