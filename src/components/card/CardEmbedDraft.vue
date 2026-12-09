<!--
  - SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<form class="card-draft" :aria-busy="saving" @submit.prevent="createCard">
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
				v-focus
				:label="t('deck', 'Title')"
				required
				:maxlength="255" />
			<div class="card-draft__pair">
				<NcSelect v-model="selectedBoard"
					:options="editableBoards"
					:input-label="t('deck', 'Select a board')"
					label="title"
					track-by="id"
					:clearable="false" />
				<NcSelect v-model="selectedStack"
					:options="availableStacks"
					:input-label="t('deck', 'Select a list')"
					:disabled="!board || loadingLists || !availableStacks.length"
					label="title"
					track-by="id"
					:clearable="false" />
			</div>
			<p v-if="!editableBoards.length" role="status">
				{{ t('deck', 'No editable boards available') }}
			</p>
			<p v-else-if="board && !availableStacks.length && !loadingLists" role="status">
				{{ t('deck', 'No lists available') }}
			</p>

			<CardDetailEntry v-if="periodPicker" :label="t('deck', 'Card dates')">
				<template #icon>
					<CalendarIcon :size="20" />
				</template>
				<CardPeriodPicker :card="dates" :save-dates="setDates" />
			</CardDetailEntry>
			<div v-else class="card-draft__pair">
				<NcDateTimePickerNative v-model="start"
					:label="t('deck', 'Start date')"
					type="datetime-local" />
				<NcDateTimePickerNative v-model="due"
					:label="t('deck', 'Due date')"
					type="datetime-local" />
			</div>
			<NcSelect v-if="board"
				v-model="labels"
				:input-label="t('deck', 'Labels')"
				:multiple="true"
				:options="board.labels"
				label="title"
				track-by="id" />
			<AssignmentSelector v-if="board"
				:key="board.id"
				:card="assignmentCard"
				:assignables="boardStore.assignables"
				@select="addAssignee"
				@remove="removeAssignee" />
			<NcTextArea v-model="description" :label="t('deck', 'Description')" :rows="5" />
		</div>
		<footer class="card-draft__actions">
			<p v-if="error" role="alert">
				{{ error }}
			</p>
			<NcButton variant="primary"
				native-type="submit"
				:disabled="!title.trim() || !selectedStack || saving || loadingLists || invalidRange">
				<template v-if="saving" #icon>
					<NcLoadingIcon :size="20" />
				</template>
				{{ t('deck', 'Create card') }}
			</NcButton>
		</footer>
	</form>
</template>

<script setup>
import { computed, reactive, ref, watch } from 'vue'
import { t } from '@nextcloud/l10n'
import { NcButton, NcDateTimePickerNative, NcLoadingIcon, NcSelect, NcTextArea, NcTextField } from '@nextcloud/vue'
import CalendarIcon from 'vue-material-design-icons/CalendarOutline.vue'
import CloseIcon from 'vue-material-design-icons/Close.vue'
import AssignmentSelector from './AssignmentSelector.vue'
import CardDetailEntry from './CardDetailEntry.vue'
import CardPeriodPicker from './CardPeriodPicker.vue'
import { BoardApi } from '../../services/BoardApi.js'
import { StackApi } from '../../services/StackApi.js'
import { useBoardStore } from '../../stores/board.js'
import { useCardStore } from '../../stores/card.js'
import { useSettingsStore } from '../../stores/settings.js'
import { useStackStore } from '../../stores/stack.js'

const props = defineProps({
	startdate: { type: String, default: null },
	duedate: { type: String, default: null },
	allDay: Boolean,
})
const emit = defineEmits(['close', 'created'])

const boardStore = useBoardStore()
const cardStore = useCardStore()
const stackStore = useStackStore()
const boardApi = new BoardApi()
const stackApi = new StackApi()
const periodPicker = useSettingsStore().configByKey('periodDatePicker') === true
const editableBoards = computed(() => boardStore.noneArchivedBoards.filter(board => !board.externalId && Number.isSafeInteger(board.id) && board.permissions?.PERMISSION_EDIT))
const board = ref(null)
const selectedBoard = ref(null)
const selectedStack = ref(null)
const availableStacks = ref([])
const title = ref('')
const description = ref('')
const labels = ref([])
const assignees = ref([])
const assignmentCard = computed(() => ({
	assignedUsers: assignees.value.map(participant => ({ participant })),
}))
const selectedEnd = normalizeDate(props.duedate)
const dates = reactive({
	startdate: normalizeDate(props.startdate),
	// Calendar's all-day end is exclusive. Store the last selected minute as the deadline.
	duedate: props.allDay && selectedEnd ? new Date(Date.parse(selectedEnd) - 60_000).toISOString() : selectedEnd,
})
const start = computed({
	get: () => dates.startdate ? new Date(dates.startdate) : null,
	set: value => { dates.startdate = normalizeDate(value) },
})
const due = computed({
	get: () => dates.duedate ? new Date(dates.duedate) : null,
	set: value => { dates.duedate = normalizeDate(value) },
})
const invalidRange = computed(() => start.value && due.value && start.value > due.value)
const loadingLists = ref(false)
const saving = ref(false)
const requestError = ref('')
const error = computed(() => invalidRange.value ? t('deck', 'Due date is before the start date') : requestError.value)

watch(selectedBoard, async (selection, previous, onCleanup) => {
	let isCurrent = true
	onCleanup(() => { isCurrent = false })
	board.value = null
	selectedStack.value = null
	availableStacks.value = []
	labels.value = []
	assignees.value = []
	requestError.value = ''
	loadingLists.value = !!selection
	if (!selection) return

	try {
		const [loadedBoard, stacks] = await Promise.all([
			boardApi.loadById(selection.id),
			stackApi.loadStacks(selection.id),
		])
		if (!isCurrent) return
		if (loadedBoard.archived || loadedBoard.deletedAt || !loadedBoard.permissions?.PERMISSION_EDIT) {
			requestError.value = t('deck', 'Could not load lists')
			return
		}
		boardStore.setCurrentBoard(loadedBoard)
		boardStore.setAssignableUsers(loadedBoard.users)
		board.value = loadedBoard
		availableStacks.value = stacks.sort((a, b) => a.order - b.order)
	} catch {
		if (isCurrent) requestError.value = t('deck', 'Could not load lists')
	} finally {
		if (isCurrent) loadingLists.value = false
	}
})

/**
 * Match the ISO dates accepted by Deck's existing cards API.
 * @param value
 */
function normalizeDate(value) {
	if (!value) return null
	const date = new Date(value)
	return Number.isFinite(date.getTime()) ? date.toISOString() : null
}

/**
 * Apply the shared period picker's result to the draft.
 * @param value
 */
function setDates(value) {
	Object.assign(dates, value)
}

/**
 * Add an assignment to the draft before sending it to the server.
 * @param participant
 */
function addAssignee(participant) {
	if (participant) assignees.value.push(participant)
}

/**
 * Remove the selected assignment from the draft.
 * @param participant
 */
function removeAssignee(participant) {
	assignees.value = assignees.value.filter(item => item.uid !== participant.uid || item.type !== participant.type)
}

/** Create the card with the authenticated user's normal Deck permissions. */
async function createCard() {
	if (!selectedStack.value || !board.value || !title.value.trim() || invalidRange.value || saving.value || loadingLists.value) return
	saving.value = true
	requestError.value = ''
	try {
		const { id: stackId } = selectedStack.value
		const card = await cardStore.addCard({
			title: title.value.trim(),
			stackId,
			description: description.value,
			...dates,
			labels: labels.value.map(label => label.id),
			users: assignees.value.map(user => ({ id: user.uid, type: user.type })),
		})
		for (const { cards, ...stack } of availableStacks.value) {
			stackStore.addStack(stack)
		}
		// The create response does not return the assignments and labels added afterwards.
		try {
			await stackStore.loadStacks(board.value.id)
		} catch {
			// The card was already created. Open it even if the refresh fails.
		}
		emit('created', card.id)
	} catch {
		requestError.value = t('deck', 'Could not create the card')
	} finally {
		saving.value = false
	}
}
</script>

<style scoped lang="scss">
.card-draft {
	display: grid;
	grid-template-rows: auto minmax(0, 1fr) auto;
	block-size: 100%;
}

.card-draft__header,
.card-draft__actions {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: 12px;
	padding: 12px 20px;
}

.card-draft__header {
	border-bottom: 1px solid var(--color-border);

	h2 {
		margin: 0;
	}
}

.card-draft__fields {
	display: flex;
	flex-direction: column;
	gap: 16px;
	overflow: auto;
	padding: 16px 20px;
}

.card-draft__pair {
	display: grid;
	grid-template-columns: repeat(auto-fit, minmax(min(100%, 220px), 1fr));
	gap: 12px;
}

.card-draft__actions {
	justify-content: end;
	border-top: 1px solid var(--color-border);

	p {
		color: var(--color-error-text);
		margin-inline-end: auto;
	}
}
</style>
