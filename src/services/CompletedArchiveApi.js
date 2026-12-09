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
