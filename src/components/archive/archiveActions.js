/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { emit } from '@nextcloud/event-bus'
import { showConfirmation, showError, showInfo, showSuccess, showWarning } from '@nextcloud/dialogs'
import { translate as t, translatePlural as n } from '@nextcloud/l10n'
import { archiveCompleted } from '../../services/CompletedArchiveApi.js'
import { useCardStore } from '../../stores/card.js'
import { useBoardStore } from '../../stores/board.js'
import { useStackStore } from '../../stores/stack.js'

/**
 * Open the editor in the app dialog, outside the menu that launched it.
 *
 * @param {string} scope Rule scope
 * @param {number} entityId Board, list, or card identifier
 */
export function editArchiveRule(scope, entityId) {
	emit('deck:auto-archive:edit', { scope, entityId })
}

/**
 * Confirm a manual archive and update the local cards after the write.
 *
 * @param {string} scope Archive scope
 * @param {number} entityId Board or list identifier, or 0 for all boards
 * @param {string} label Confirmation heading
 */
export async function confirmArchiveCompleted(scope, entityId, label) {
	const confirmed = await showConfirmation({
		name: label,
		text: t('deck', 'Completed cards will move to the archive and keep their completion dates. You can restore them from the archive.'),
		labelConfirm: t('deck', 'Archive completed cards'),
	})
	if (!confirmed) return

	try {
		const { cardIds, failed } = await archiveCompleted(scope, entityId)
		const archived = new Set(cardIds)
		for (const card of useCardStore().cards) {
			if (archived.has(card.id)) {
				card.archived = true
			}
		}

		if (failed) {
			showWarning(n('deck', 'Archived %n completed card. Some cards could not be processed.', 'Archived %n completed cards. Some cards could not be processed.', cardIds.length))
		} else if (cardIds.length) {
			showSuccess(n('deck', 'Archived %n completed card', 'Archived %n completed cards', cardIds.length))
		} else {
			showInfo(t('deck', 'There are no completed cards to archive.'))
		}
	} catch (error) {
		console.error('Failed to archive completed cards', error)
		showError(t('deck', 'Could not archive completed cards.'))
		return
	}

	const boardStore = useBoardStore()
	if (boardStore.showArchived && boardStore.currentBoard) {
		await useStackStore().loadArchivedStacks(boardStore.currentBoard.id)
	}
}
