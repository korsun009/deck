/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { showConfirmation, showError, showInfo, showSuccess, showWarning } from '@nextcloud/dialogs'
import { translate as t, translatePlural as n } from '@nextcloud/l10n'
import { archiveCompleted } from '../../services/CompletedArchiveApi.js'
import { useCardStore } from '../../stores/card.js'
import { useBoardStore } from '../../stores/board.js'
import { useStackStore } from '../../stores/stack.js'

/**
 * Confirm a manual archive and update the local cards after the write.
 *
 * @param {string} scope Archive scope
 * @param {number} entityId Board or list identifier, or 0 for all boards
 */
export async function confirmArchiveCompleted(scope, entityId) {
	const scopeText = {
		stack: t('deck', 'Move completed cards in this list to the archive?'),
		board: t('deck', 'Move completed cards on this board to the archive?'),
		user: t('deck', 'Move completed cards on all editable boards to the archive?'),
	}
	const confirmed = await showConfirmation({
		name: t('deck', 'Archive completed?'),
		text: scopeText[scope],
		labelConfirm: t('deck', 'Archive'),
		labelReject: t('deck', 'Cancel'),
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
