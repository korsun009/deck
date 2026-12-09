<!--
  - SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="date-shortcut-settings">
		<ul v-if="shortcuts.length" class="date-shortcut-list">
			<li v-for="shortcut in shortcuts" :key="shortcut.id" class="date-shortcut-list__row">
				<div class="date-shortcut-list__details">
					<strong dir="auto">{{ dateShortcutName(shortcut, t) }}</strong>
					<span>{{ shortcutSummary(shortcut) }}</span>
				</div>
				<NcButton variant="tertiary"
					:aria-label="t('deck', 'Edit shortcut: {name}', { name: dateShortcutName(shortcut, t) })"
					:disabled="saving"
					data-cy="edit-date-shortcut"
					@click="openEditor(shortcut)">
					<template #icon>
						<PencilIcon :size="20" />
					</template>
				</NcButton>
				<NcButton variant="tertiary"
					:aria-label="t('deck', 'Remove shortcut: {name}', { name: dateShortcutName(shortcut, t) })"
					:disabled="saving"
					data-cy="remove-date-shortcut"
					@click="removeShortcut(shortcut.id)">
					<template #icon>
						<DeleteIcon :size="20" />
					</template>
				</NcButton>
			</li>
		</ul>
		<p v-else>
			{{ t('deck', 'No date shortcuts') }}
		</p>

		<div v-if="!draft">
			<NcButton :disabled="saving || shortcuts.length >= MAX_DATE_SHORTCUTS"
				data-cy="add-date-shortcut"
				@click="openEditor()">
				<template #icon>
					<PlusIcon :size="20" />
				</template>
				{{ t('deck', 'Add shortcut') }}
			</NcButton>
		</div>

		<form v-else
			class="date-shortcut-form"
			data-cy="date-shortcut-form"
			@submit.prevent="saveShortcut">
			<label>
				{{ t('deck', 'Shortcut name') }}
				<input ref="nameField"
					v-model="draft.name"
					type="text"
					:maxlength="MAX_SHORTCUT_NAME_LENGTH"
					:placeholder="stockName"
					:required="!stockName"
					:disabled="saving">
			</label>
			<label>
				{{ t('deck', 'Dates to set') }}
				<select v-model="draft.kind" :disabled="saving">
					<option v-for="option in kinds" :key="option.value" :value="option.value">{{ option.label }}</option>
				</select>
			</label>

			<fieldset v-for="boundary in boundaryFields" :key="boundary.key" :disabled="saving">
				<legend>{{ boundary.label }}</legend>
				<div class="date-shortcut-form__boundary">
					<label>
						{{ t('deck', 'Relative to') }}
						<select v-model="draft[boundary.key].anchor">
							<option value="today">{{ t('deck', 'Today') }}</option>
							<option value="saturday">{{ t('deck', 'Saturday') }}</option>
							<option value="nextMonday">{{ t('deck', 'Next Monday') }}</option>
						</select>
					</label>
					<label>
						{{ t('deck', 'Days after') }}
						<input v-model.number="draft[boundary.key].days"
							type="number"
							min="0"
							:max="MAX_SHORTCUT_DAY_OFFSET"
							required>
					</label>
					<label>
						{{ t('deck', 'Time (optional)') }}
						<input v-model="draft[boundary.key].time" type="time">
					</label>
				</div>
			</fieldset>

			<div class="date-shortcut-form__buttons">
				<NcButton :disabled="saving" @click="closeEditor">
					{{ t('deck', 'Cancel') }}
				</NcButton>
				<NcButton type="submit" variant="primary" :disabled="saving">
					{{ t('deck', 'Save') }}
				</NcButton>
			</div>
		</form>
		<p v-if="error" class="date-shortcut-error" role="alert">
			{{ error }}
		</p>
	</div>
</template>

<script setup>
import { computed, nextTick, ref } from 'vue'
import { translate as t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import DeleteIcon from 'vue-material-design-icons/TrashCanOutline.vue'
import PencilIcon from 'vue-material-design-icons/PencilOutline.vue'
import PlusIcon from 'vue-material-design-icons/Plus.vue'
import { useSettingsStore } from '../stores/settings.js'
import {
	MAX_DATE_SHORTCUTS,
	MAX_SHORTCUT_DAY_OFFSET,
	MAX_SHORTCUT_NAME_LENGTH,
	dateShortcutName,
	dateShortcutsFor,
	isDateShortcutOrdered,
} from '../helpers/dateShortcuts.js'

const settings = useSettingsStore()
const shortcuts = computed(() => dateShortcutsFor(settings.configByKey('dateShortcuts')))
const draft = ref(null)
const error = ref('')
const saving = ref(false)
const nameField = ref(null)
let editorTrigger

const kinds = [
	{ value: 'start', label: t('deck', 'Start date only') },
	{ value: 'end', label: t('deck', 'Due date only') },
	{ value: 'range', label: t('deck', 'Start and due dates') },
]
const boundaries = [
	{ key: 'start', label: t('deck', 'Start date') },
	{ key: 'end', label: t('deck', 'Due date') },
]
const boundaryFields = computed(() => boundaries.filter(({ key }) => draft.value.kind === 'range' || draft.value.kind === key))
const stockName = computed(() => dateShortcutName({ id: draft.value?.id, name: null }, t))
const defaultBoundary = () => ({ anchor: 'today', days: 0, time: '' })
const shortcutKind = ({ start, end }) => start ? (end ? 'range' : 'start') : 'end'

/**
 * Summarize which dates a preset sets and any explicit times.
 *
 * @param {object} shortcut Date shortcut
 * @return {string}
 */
function shortcutSummary(shortcut) {
	const label = kinds.find(option => option.value === shortcutKind(shortcut)).label
	const times = [shortcut.start?.time, shortcut.end?.time].filter(Boolean)
	return times.length ? label + ' · ' + times.join(' – ') : label
}

/**
 * Open the editor with a copy so cancellation leaves the saved list intact.
 *
 * @param {object} [shortcut] Date shortcut to edit
 */
async function openEditor(shortcut) {
	error.value = ''
	editorTrigger = document.activeElement
	draft.value = {
		id: shortcut?.id ?? null,
		name: shortcut?.name ?? '',
		kind: shortcut ? shortcutKind(shortcut) : 'end',
		start: shortcut?.start ? { ...shortcut.start } : defaultBoundary(),
		end: shortcut?.end ? { ...shortcut.end } : defaultBoundary(),
	}
	await nextTick()
	nameField.value?.focus()
}

/** Discard the editor draft and return focus to its trigger if available. */
function closeEditor() {
	draft.value = null
	error.value = ''
	nextTick(() => editorTrigger?.focus())
}

/**
 * Save the complete ordered list before reporting success.
 *
 * @param {object[]} value Updated list of shortcuts
 * @return {Promise<boolean>}
 */
async function persist(value) {
	if (saving.value) return false
	saving.value = true
	error.value = ''
	try {
		await settings.setConfig({ dateShortcuts: value })
		return true
	} catch {
		error.value = t('deck', 'Could not save date shortcuts.')
		return false
	} finally {
		saving.value = false
	}
}

/** Save a new shortcut or replace the selected shortcut. */
async function saveShortcut() {
	const { id, kind, name, start, end } = draft.value
	const trimmedName = name.trim()
	if (!trimmedName && !stockName.value) {
		error.value = t('deck', 'Enter a shortcut name.')
		nameField.value?.focus()
		return
	}

	let newId = 1
	while (shortcuts.value.some(shortcut => shortcut.id === 'custom-' + newId)) newId++
	const shortcut = {
		id: id ?? 'custom-' + newId,
		name: trimmedName || null,
		start: kind === 'end' ? null : start,
		end: kind === 'start' ? null : end,
	}
	if (!isDateShortcutOrdered(shortcut)) {
		error.value = t('deck', 'The start must be on or before the due date every day of the week.')
		return
	}

	const value = id
		? shortcuts.value.map(existing => existing.id === id ? shortcut : existing)
		: [...shortcuts.value, shortcut]
	if (await persist(value)) closeEditor()
}

/**
 * Delete one shortcut and persist the remaining list.
 *
 * @param {string} id Shortcut identifier
 */
async function removeShortcut(id) {
	if (await persist(shortcuts.value.filter(shortcut => shortcut.id !== id)) && draft.value?.id === id) {
		closeEditor()
	}
}
</script>

<style scoped>
.date-shortcut-settings,
.date-shortcut-list__details,
.date-shortcut-form,
.date-shortcut-form label {
	display: grid;
	gap: 6px;
}

.date-shortcut-list__row {
	display: flex;
	align-items: center;
	gap: 4px;
	padding-block: 4px;
	border-block-end: 1px solid var(--color-border);
}

.date-shortcut-list__details {
	flex: 1;
	min-width: 0;
	overflow-wrap: anywhere;
}

.date-shortcut-list__details span {
	color: var(--color-text-maxcontrast);
}

.date-shortcut-form {
	gap: 12px;
	padding-block: 8px;
}

.date-shortcut-form input,
.date-shortcut-form select {
	width: 100%;
	min-width: 0;
	margin: 0;
}

.date-shortcut-form fieldset {
	min-width: 0;
	padding: 8px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large);
}

.date-shortcut-form legend {
	padding-inline: 4px;
}

.date-shortcut-form__boundary {
	display: grid;
	grid-template-columns: repeat(auto-fit, minmax(min(100%, 120px), 1fr));
	gap: 8px;
}

.date-shortcut-form__buttons {
	display: flex;
	justify-content: flex-end;
	gap: 8px;
}

.date-shortcut-error {
	color: var(--color-error-text);
}
</style>
