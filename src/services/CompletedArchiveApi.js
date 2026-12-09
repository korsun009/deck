/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

/**
 *
 * @param board
 */
export function canArchiveOnBoard(board) {
	return !!board?.permissions?.PERMISSION_EDIT && !board.archived && !board.deletedAt && board.externalId == null
}

/**
 *
 * @param scope
 * @param entityId
 */
export async function archiveCompleted(scope, entityId) {
	const { data } = await axios.post(generateUrl('/apps/deck/archive/completed'), { scope, entityId })
	return data
}

/**
 *
 */
export async function listArchiveRules() {
	const { data } = await axios.get(generateUrl('/apps/deck/archive/rules'))
	return data
}

/**
 *
 * @param scope
 * @param entityId
 */
export async function loadArchiveRule(scope, entityId) {
	const { data } = await axios.get(generateUrl('/apps/deck/archive/rules/{scope}/{entityId}', { scope, entityId }))
	return data
}

/**
 *
 * @param scope
 * @param entityId
 * @param rule
 */
export async function saveArchiveRule(scope, entityId, rule) {
	const { data } = await axios.put(generateUrl('/apps/deck/archive/rules/{scope}/{entityId}', { scope, entityId }), rule)
	return data
}

/**
 * Remove an explicit rule so the parent applies again.
 *
 * @param {string} scope Rule scope
 * @param {number} entityId Target identifier
 */
export async function deleteArchiveRule(scope, entityId) {
	await axios.delete(generateUrl('/apps/deck/archive/rules/{scope}/{entityId}', { scope, entityId }))
}

/**
 * Load available targets at the next level of the archive rule picker.
 *
 * @param {string} scope List or card scope
 * @param {number} entityId Identifier of the containing board or list
 * @param {string} query Optional card title or identifier search
 * @param {AbortSignal} signal Lookup cancellation signal
 * @return {Promise<object[]>} Accessible targets
 */
export async function loadArchiveTargets(scope, entityId, query, signal) {
	const { data } = await axios.get(generateUrl('/apps/deck/archive/targets/{scope}/{entityId}', { scope, entityId }), {
		params: { query },
		signal,
	})
	return data
}
