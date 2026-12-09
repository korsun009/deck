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
		<div v-else class="modal__card">
			<CardSidebar :id="cardId" embedded @close="close" />
			<CardMoveDialog />
			<ArchiveRuleDialog />
		</div>
	</div>
</template>

<script setup>
import { nextTick, onMounted, ref, watch } from 'vue'
import { NcButton, NcLoadingIcon } from '@nextcloud/vue'
import { loadState } from '@nextcloud/initial-state'
import CardSidebar from '../components/card/CardSidebar.vue'
import ArchiveRuleDialog from '../components/archive/ArchiveRuleDialog.vue'
import CardMoveDialog from '../CardMoveDialog.vue'
import { useBoardStore } from '../stores/board.js'
import { useCardStore } from '../stores/card.js'
import { useSettingsStore } from '../stores/settings.js'
import { useStackStore } from '../stores/stack.js'

const { cardId, boardId } = loadState('deck', 'cardEmbed', { cardId: 0, boardId: null })
const boards = useBoardStore()
const cards = useCardStore()
const settings = useSettingsStore()
const loading = ref(true)
const failed = ref(false)

/** Report closure to the containing Calendar dialog. */
function close() {
	if (window.parent !== window) {
		window.parent.postMessage({ type: 'deck:card-embed-close', cardId }, window.location.origin)
	} else {
		window.history.back()
	}
}

onMounted(async () => {
	settings.setFullApp(false)
	try {
		if (boardId === null) {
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
		window.parent.postMessage({ type: 'deck:card-embed-ready', cardId }, window.location.origin)
	}
})

watch(() => cards.cardById(cardId), (card, previous) => {
	if (!card && previous && !loading.value) close()
})
</script>

<style scoped lang="scss">
.deck-card-embed {
	block-size: 100dvh;
	background: var(--color-main-background);

	.modal__card {
		block-size: 100%;
	}

	:deep(.modal__card .app-sidebar) {
		box-sizing: border-box;
		min-block-size: 0;
		block-size: 100%;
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
