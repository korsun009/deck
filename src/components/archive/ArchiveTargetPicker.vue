<!--
  - SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="archive-target-picker">
		<NcSelect :model-value="board"
			:options="boards"
			:input-label="t('deck', 'Select a board')"
			:placeholder="t('deck', 'Select a board')"
			data-cy="archive-target-board"
			label="title"
			track-by="id"
			@update:model-value="selectBoard" />
		<NcSelect v-if="scope !== 'board' && board"
			:model-value="stack"
			:options="stacks"
			:input-label="t('deck', 'Select a list')"
			:placeholder="t('deck', 'Select a list')"
			:loading="loadingStacks"
			data-cy="archive-target-stack"
			label="title"
			track-by="id"
			@update:model-value="selectStack" />
		<NcSelect v-if="scope === 'card' && stack"
			:model-value="card"
			:options="cards"
			:input-label="t('deck', 'Select a card')"
			:placeholder="t('deck', 'Search by card title or ID')"
			:loading="loadingCards"
			:filterable="false"
			data-cy="archive-target-card"
			label="label"
			track-by="id"
			@search="searchCards"
			@update:model-value="selectCard" />
		<p v-if="loadError" role="alert">
			{{ t('deck', 'Could not load automatic archive targets.') }}
		</p>
	</div>
</template>

<script setup>
import { computed, onBeforeUnmount, ref } from 'vue'
import { translate as t } from '@nextcloud/l10n'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import { useDebounceFn } from '@vueuse/core'
import { canArchiveOnBoard, loadArchiveTargets } from '../../services/CompletedArchiveApi.js'
import { useBoardStore } from '../../stores/board.js'

const { scope } = defineProps({
	scope: { type: String, required: true },
})
const emit = defineEmits(['select'])

const board = ref(null)
const stack = ref(null)
const card = ref(null)
const stacks = ref([])
const cards = ref([])
const loadingStacks = ref(false)
const loadingCards = ref(false)
const loadError = ref(false)
const boardStore = useBoardStore()
let pendingStacks
let pendingCards

const boards = computed(() => {
	if (!Array.isArray(boardStore.boards)) return []
	return boardStore.boards
		.filter(canArchiveOnBoard)
		.sort((left, right) => left.title.localeCompare(right.title))
})

/**
 * Choose the board and load its active lists when the scope needs them.
 *
 * @param {object|null} next Board selection
 */
async function selectBoard(next) {
	board.value = next
	stack.value = null
	card.value = null
	stacks.value = []
	cards.value = []
	loadError.value = false
	pendingStacks?.abort()
	pendingCards?.abort()
	loadingStacks.value = false
	loadingCards.value = false
	emit('select', scope === 'board' ? next?.id : null)
	if (scope === 'board' || !next) return

	const request = new AbortController()
	pendingStacks = request
	loadingStacks.value = true
	try {
		const options = await loadArchiveTargets('stack', next.id, '', request.signal)
		if (!request.signal.aborted) stacks.value = options
	} catch {
		if (!request.signal.aborted) loadError.value = true
	} finally {
		if (pendingStacks === request) loadingStacks.value = false
	}
}

/**
 * Choose the list and offer its cards, including archived cards.
 *
 * @param {object|null} next List selection
 */
function selectStack(next) {
	pendingCards?.abort()
	loadingCards.value = false
	stack.value = next
	card.value = null
	cards.value = []
	loadError.value = false
	emit('select', scope === 'stack' ? next?.id : null)
	if (scope === 'card' && next) loadCards(next.id, '')
}

/**
 * Apply the current card selection.
 *
 * @param {object|null} next Card selection
 */
function selectCard(next) {
	card.value = next
	emit('select', next?.id)
}

/**
 * Refresh the card search within the current list.
 *
 * @param {number} stackId List identifier
 * @param {string} query Search text
 */
async function loadCards(stackId, query) {
	if (stack.value?.id !== stackId) return
	pendingCards?.abort()
	const request = new AbortController()
	pendingCards = request
	loadingCards.value = true
	loadError.value = false
	try {
		const choices = await loadArchiveTargets('card', stackId, query, request.signal)
		if (request.signal.aborted) return
		cards.value = choices.map(item => ({
			...item,
			label: item.archived
				? t('deck', '{title} (#{id}, archived)', item)
				: t('deck', '{title} (#{id})', item),
		}))
	} catch {
		if (!request.signal.aborted) loadError.value = true
	} finally {
		if (pendingCards === request) loadingCards.value = false
	}
}

const debouncedCardSearch = useDebounceFn(loadCards, 250)

/**
 * Search the list that was selected when the query was entered.
 *
 * @param {string} query Search text
 */
function searchCards(query) {
	if (stack.value) debouncedCardSearch(stack.value.id, query)
}

onBeforeUnmount(() => {
	pendingStacks?.abort()
	pendingCards?.abort()
	stack.value = null
})
</script>

<style scoped>
.archive-target-picker {
	display: grid;
	grid-template-columns: repeat(auto-fit, minmax(min(100%, 12rem), 1fr));
	gap: 8px;
}

.archive-target-picker :deep(.select) {
	inline-size: 100%;
	min-inline-size: 0;
}
</style>
