<!--
  - SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<form ref="form"
		class="card-draft"
		:aria-busy="saving"
		@submit.prevent="createCard">
		<header class="card-draft__header">
			<h2>{{ t('deck', 'Create card') }}</h2>
			<NcButton variant="tertiary"
				:aria-label="t('deck', 'Close')"
				:disabled="saving"
				@click="emit('close')">
				<template #icon>
					<CloseIcon :size="20" />
				</template>
			</NcButton>
		</header>
		<div class="card-draft__fields">
			<NcTextField v-model="title"
				:label="t('deck', 'Title')"
				:disabled="saving"
				autofocus
				required
				:maxlength="255" />
			<NcSelect v-model="selectedBoard"
				:options="editableBoards"
				:input-label="t('deck', 'Select a board')"
				:disabled="saving"
				placement="top"
				label="title"
				track-by="id"
				:clearable="false" />
			<NcSelect v-model="selectedStack"
				:options="availableStacks"
				:input-label="t('deck', 'Select a list')"
				:loading="loadingLists"
				:disabled="saving || !availableStacks.length"
				placement="top"
				label="title"
				track-by="id"
				:clearable="false" />
			<p v-if="!editableBoards.length" role="status">
				{{ t('deck', 'No editable boards available') }}
			</p>
			<p v-else-if="selectedBoard && !loadingLists && !availableStacks.length && !error" role="status">
				{{ t('deck', 'No lists available') }}
			</p>
			<p v-if="error" class="card-draft__error" role="alert">
				{{ error }}
			</p>
		</div>
		<footer class="card-draft__actions">
			<NcButton variant="primary" type="submit" :disabled="!title.trim() || !selectedStack || saving || loadingLists">
				<template v-if="saving" #icon>
					<NcLoadingIcon :size="20" />
				</template>
				{{ t('deck', 'Create card') }}
			</NcButton>
		</footer>
	</form>
</template>

<script setup>
import { computed, ref, watch } from 'vue'
import { useResizeObserver } from '@vueuse/core'
import { t } from '@nextcloud/l10n'
import { NcButton, NcLoadingIcon, NcSelect, NcTextField } from '@nextcloud/vue'
import CloseIcon from 'vue-material-design-icons/Close.vue'
import { BoardApi } from '../../services/BoardApi.js'
import { StackApi } from '../../services/StackApi.js'
import { useBoardStore } from '../../stores/board.js'
import { useCardStore } from '../../stores/card.js'
import { useStackStore } from '../../stores/stack.js'

const props = defineProps({
	startdate: { type: String, default: null },
	duedate: { type: String, default: null },
	allDay: Boolean,
})
const emit = defineEmits(['close', 'created', 'resize'])
const form = ref(null)
useResizeObserver(form, ([entry]) => emit('resize', entry.target.offsetHeight))
const boardStore = useBoardStore()
const cardStore = useCardStore()
const stackStore = useStackStore()
const boardApi = new BoardApi()
const stackApi = new StackApi()
const editableBoards = computed(() => boardStore.noneArchivedBoards.filter(board => !board.externalId && Number.isSafeInteger(board.id) && board.permissions?.PERMISSION_EDIT))
const selectedBoard = ref(null)
const selectedStack = ref(null)
const availableStacks = ref([])
const title = ref('')
const loadingLists = ref(false)
const saving = ref(false)
const error = ref('')
const startdate = normalizeDate(props.startdate)
// Calendar's all-day end is exclusive. Store the last selected minute as the deadline.
const duedate = normalizeDate(props.duedate, props.allDay ? 60_000 : 0)

watch(selectedBoard, async (selection, previous, onCleanup) => {
	let isCurrent = true
	onCleanup(() => { isCurrent = false })
	selectedStack.value = null
	availableStacks.value = []
	error.value = ''
	loadingLists.value = !!selection
	if (!selection) return

	try {
		const [board, stacks] = await Promise.all([
			boardApi.loadById(selection.id),
			stackApi.loadStacks(selection.id),
		])
		if (!isCurrent) return
		if (!board.permissions?.PERMISSION_EDIT || board.archived || board.deletedAt) {
			throw new Error('Board is not editable')
		}
		boardStore.setCurrentBoard(board)
		boardStore.setAssignableUsers(board.users)
		availableStacks.value = stacks.map(({ cards, ...stack }) => stack).sort((a, b) => a.order - b.order)
		for (const stack of availableStacks.value) stackStore.addStack(stack)
	} catch {
		if (isCurrent) error.value = t('deck', 'Could not load lists')
	} finally {
		if (isCurrent) loadingLists.value = false
	}
})

/**
 * Normalize Calendar's initial date for the card creation API.
 * @param {string|null} value ISO date from Calendar
 * @param {number} offset Milliseconds to subtract from an exclusive end
 */
function normalizeDate(value, offset = 0) {
	if (!value) return null
	const time = Date.parse(value)
	return Number.isFinite(time) ? new Date(time - offset).toISOString() : null
}

/** Create the card and hand it directly to the regular Deck editor. */
async function createCard() {
	if (!selectedStack.value || !title.value.trim() || saving.value || loadingLists.value) return
	saving.value = true
	error.value = ''
	try {
		const card = await cardStore.addCard({
			title: title.value.trim(),
			stackId: selectedStack.value.id,
			startdate,
			duedate,
		})
		emit('created', card.id)
	} catch {
		error.value = t('deck', 'Could not create the card')
	} finally {
		saving.value = false
	}
}
</script>

<style scoped lang="scss">
.card-draft {
	display: flex;
	flex-direction: column;
	padding: 8px 14px 12px;
	gap: 8px;
}

.card-draft__header,
.card-draft__actions {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: 12px;
}

.card-draft__header {
	h2 {
		margin: 0;
		font-size: 18px;
	}
}

.card-draft__fields {
	display: grid;
	grid-template-columns: repeat(2, minmax(0, 1fr));
	gap: 8px;

	> :first-child,
	> p {
		grid-column: 1 / -1;
	}
}

.card-draft__actions {
	justify-content: end;
}

.card-draft__error {
	color: var(--color-error-text);
}

@media (max-width: 340px) {
	.card-draft__fields {
		grid-template-columns: minmax(0, 1fr);
	}
}
</style>
