/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it, jest } from '@jest/globals'
import axios from '@nextcloud/axios'
import { CardApi } from './CardApi.js'

jest.mock('@nextcloud/axios', () => ({ __esModule: true, default: { put: jest.fn() } }), { virtual: true })
jest.mock('@nextcloud/router', () => ({
	generateUrl: (url, params) => url.replace('{cardId}', params?.cardId),
}), { virtual: true })

describe('partial card edits', () => {
	beforeEach(() => {
		axios.put.mockReset().mockResolvedValue({ data: { id: 21 } })
	})

	it('updates a period without sending a stale description', async () => {
		const startdate = '2026-12-11T19:30:00Z'
		await new CardApi().rescheduleCard({ id: 21, startdate, duedate: null, description: 'Old draft' })
		expect(axios.put).toHaveBeenCalledWith('/apps/deck/cards/21/schedule', { startDate: startdate, duedate: null })
	})

	it('leaves the other date out of an independent date update', async () => {
		await new CardApi().rescheduleCard({ id: 21, duedate: null })
		expect(axios.put).toHaveBeenCalledWith('/apps/deck/cards/21/schedule', { duedate: null })
	})

	it('updates a description without sending the dates', async () => {
		await new CardApi().updateDescription({ id: 21, description: 'New text', duedate: null })
		expect(axios.put).toHaveBeenCalledWith('/apps/deck/cards/21/description', { description: 'New text' })
	})
})
