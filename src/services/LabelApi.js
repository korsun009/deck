/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { t } from '@nextcloud/l10n'

const base = generateUrl('/apps/deck')

export const labelApi = {
	async listPersonal() {
		return (await axios.get(base + '/personal-labels')).data
	},
	async createPersonal(label) {
		return (await axios.post(base + '/personal-labels', label)).data
	},
	async updatePersonal(label) {
		return (await axios.put(base + '/personal-labels/' + label.id, label)).data
	},
	async deletePersonal(id) {
		await axios.delete(base + '/personal-labels/' + id)
	},
	async board(boardId) {
		return (await axios.get(base + '/boards/' + boardId + '/label-hub')).data
	},
	async applyPersonal(boardId, id) {
		return (await axios.post(base + '/boards/' + boardId + '/personal-labels/' + id)).data
	},
}

/**
 * @param {Error} error Failed request
 * @return {string} A translated message for the tag editor
 */
export function labelErrorMessage(error) {
	const { message, data } = error.response?.data ?? {}
	if (message === 'personal-label-title') {
		return t('deck', 'A personal tag with this name already exists.')
	}
	if (message === 'board-label-title') {
		return t('deck', 'A tag with this name already exists on {board}.', { board: data.boardTitle })
	}
	if (message === 'title must be unique') {
		return t('deck', 'A tag with this name already exists on this board.')
	}
	if (message === 'list-label-title') {
		return t('deck', 'A tag with this name already exists in this list.')
	}
	return t('deck', 'Could not save tag changes.')
}
