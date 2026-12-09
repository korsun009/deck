<!--
  - SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="deck-card-embed">
		<div v-if="loading" class="deck-card-embed__state" role="status">
			<NcLoadingIcon :size="30" />
		</div>
		<div v-else-if="failed" class="deck-card-embed__state" role="alert">
			<p>{{ t('deck', 'This card could not be opened') }}</p>
			<NcButton variant="primary" @click="close">
				{{ t('deck', 'Close') }}
			</NcButton>
		</div>
		<CardEmbedDraft v-else-if="activeCardId === null"
			:startdate="startdate"
			:duedate="duedate"
			:all-day="allDay"
			@resize="height => notifyParent('deck:card-embed-size', { height })"
			@created="openCreatedCard"
			@close="close" />
		<div v-else class="deck-card-embed__editor">
			<CardSidebar :id="activeCardId" embedded @close="close" />
			<CardMoveDialog />
		</div>
	</div>
</template>

<script setup>
import { nextTick, onMounted, ref, watch } from 'vue'
import { NcButton, NcLoadingIcon } from '@nextcloud/vue'
import { loadState } from '@nextcloud/initial-state'
import CardSidebar from '../components/card/CardSidebar.vue'
import CardEmbedDraft from '../components/card/CardEmbedDraft.vue'
import CardMoveDialog from '../CardMoveDialog.vue'
import { useBoardStore } from '../stores/board.js'
import { useCardStore } from '../stores/card.js'
import { useSettingsStore } from '../stores/settings.js'
import { useStackStore } from '../stores/stack.js'

const { cardId, boardId, startdate, duedate, allDay } = loadState('deck', 'cardEmbed', { cardId: 0, boardId: null })
const boards = useBoardStore()
const cards = useCardStore()
const settings = useSettingsStore()
const loading = ref(true)
const failed = ref(false)
const activeCardId = ref(cardId)

/**
 * Send an event scoped to the original embed session, including new-card drafts.
 * @param {string} type Embed event name
 * @param {object} details Event payload
 */
function notifyParent(type, details = {}) {
	window.parent.postMessage({ ...details, type, cardId }, window.location.origin)
}

/** Report closure to the containing Calendar dialog. */
function close() {
	if (window.parent !== window) {
		notifyParent('deck:card-embed-close')
	} else {
		window.history.back()
	}
}

/**
 * Replace the draft with the complete editor once the card has been saved.
 * @param id
 */
function openCreatedCard(id) {
	activeCardId.value = id
	notifyParent('deck:card-embed-changed')
}

onMounted(async () => {
	settings.setFullApp(false)
	try {
		if (cardId === null) {
			await boards.loadBoards()
		} else if (boardId === null) {
			failed.value = true
		} else {
			await Promise.all([boards.loadBoardById(boardId), useStackStore().loadStacks(boardId), boards.loadBoards()])
			failed.value = !cards.cardById(cardId)
		}
	} catch {
		failed.value = true
	} finally {
		loading.value = false
	}
	await nextTick()
	if (window.parent !== window) {
		notifyParent('deck:card-embed-ready')
	}
})

watch(() => cards.cardById(activeCardId.value), (card, previous) => {
	if ((!card || card.archived || card.deletedAt) && previous && !loading.value) close()
})
</script>

<style scoped lang="scss">
.deck-card-embed {
	block-size: 100%;
	overflow: hidden;
	background: var(--color-main-background);
}

.deck-card-embed:has(.card-draft) {
	overflow-y: auto;
}

.deck-card-embed__editor {
	block-size: 100%;
	inline-size: 100%;

	:deep(.app-sidebar) {
		position: relative !important;
		inset: 0 !important;
		box-sizing: border-box;
		margin: 0;
		border: 0;
		border-radius: 0;
		min-block-size: 0;
		block-size: 100%;
		inline-size: 100% !important;
		max-inline-size: none !important;
	}
}

.deck-card-embed__state {
	display: grid;
	block-size: 100%;
	place-content: center;
	justify-items: center;
	gap: 12px;
}
</style>
