<!--
  - SPDX-FileCopyrightText: 2023 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<CardDetailEntry :label="$slots.picker ? t('deck', 'Card dates') : t('deck', 'Assign a due date to this card…')" data-test="due-date-selector">
		<template #icon>
			<Calendar v-if="!card.done" :size="20" />
			<CalendarCheck v-else :size="20" />
		</template>
		<template v-if="!card.done && !card.archived && canEdit">
			<slot v-if="$slots.picker" name="picker" />
			<NcDateTimePickerNative v-else-if="duedate"
				id="card-duedate-picker"
				v-model="duedate"
				:placeholder="t('deck', 'Set a due date')"
				:hide-label="true"
				type="datetime-local" />
			<NcActions v-if="reminderOptions.length || duedate || !$slots.picker"
				:menu-name="!duedate && !$slots.picker ? t('deck', 'Add due date') : t('deck', 'Date shortcuts')"
				:disabled="applyingShortcut"
				variant="tertiary"
				data-cy-due-date-actions
				@open="shortcutReferenceDate = new Date()">
				<template v-if="!duedate && !$slots.picker" #icon>
					<Plus :size="20" />
				</template>
				<NcActionButton v-for="shortcut in reminderOptions"
					:key="shortcut.key"
					close-after-click
					:data-cy-due-date-shortcut="shortcut.key"
					@click="() => selectShortcut(shortcut)">
					{{ shortcut.label }}
				</NcActionButton>
				<NcActionSeparator v-if="reminderOptions.length && (duedate || !$slots.picker)" />

				<NcActionButton v-if="!duedate && !$slots.picker"
					close-after-click
					data-cy-due-date-pick
					@click="initDate">
					<template #icon>
						<Plus :size="20" />
					</template>
					{{ t('deck', 'Choose a date') }}
				</NcActionButton>
				<NcActionButton v-if="duedate"
					icon="icon-delete"
					close-after-click
					data-cy-due-date-remove
					@click="removeDue">
					{{ t('deck', 'Remove due date') }}
				</NcActionButton>
			</NcActions>

			<NcButton v-if="card.id && !card.done && canEdit"
				variant="secondary"
				class="completed-button"
				@click="changeCardDoneStatus()">
				<template #icon>
					<CheckIcon :size="20" />
				</template>
				{{ t('deck', 'Mark as done') }}
			</NcButton>
		</template>
		<template v-else>
			<div class="done-info">
				<span v-if="card.done" class="done-info--done">
					{{ formatReadableDate(card.done) }}
				</span>
				<span v-if="duedate" class="done-info--duedate" :class="{ 'dimmed': card.done }">
					{{ t('deck', 'Due at:') }}
					{{ formatReadableDate(duedate) }}
				</span>
			</div>
			<div v-if="canEdit" class="due-actions">
				<NcButton v-if="!card.archived"
					variant="tertiary"
					:name="t('deck', 'Not done')"
					@click="changeCardDoneStatus()">
					<template #icon>
						<ClearIcon :size="20" />
					</template>
				</NcButton>
				<NcButton variant="secondary" @click="archiveUnarchiveCard()">
					<template #icon>
						<ArchiveIcon :size="20" />
					</template>
					{{ card.archived ? t('deck', 'Unarchive card') : t('deck', 'Archive card') }}
				</NcButton>
			</div>
		</template>
	</CardDetailEntry>
</template>

<script>
import { defineComponent } from 'vue'
import { mapActions } from 'pinia'
import {
	NcActionButton,
	NcActions,
	NcActionSeparator,
	NcButton,
	NcDateTimePickerNative,
} from '@nextcloud/vue'
import readableDate from '../../mixins/readableDate.js'
import { translate as t } from '@nextcloud/l10n'
import { showError } from '@nextcloud/dialogs'
import moment from '@nextcloud/moment'
import ArchiveIcon from 'vue-material-design-icons/ArchiveOutline.vue'
import Plus from 'vue-material-design-icons/Plus.vue'
import Calendar from 'vue-material-design-icons/CalendarOutline.vue'
import CalendarCheck from 'vue-material-design-icons/CalendarCheckOutline.vue'
import CheckIcon from 'vue-material-design-icons/Check.vue'
import ClearIcon from 'vue-material-design-icons/Close.vue'
import CardDetailEntry from './CardDetailEntry.vue'
import { useCardStore } from '../../stores/card.js'
import { useSettingsStore } from '../../stores/settings.js'
import {
	dateShortcutBoundary,
	dateShortcutName,
	dateShortcutsFor,
	isDateShortcutAvailable,
	isDefaultDateShortcut,
	resolveDateShortcut,
} from '../../helpers/dateShortcuts.js'

export default defineComponent({
	name: 'DueDateSelector',
	components: {
		NcButton,
		ArchiveIcon,
		ClearIcon,
		CardDetailEntry,
		Plus,
		Calendar,
		CalendarCheck,
		CheckIcon,
		NcActions,
		NcActionButton,
		NcActionSeparator,
		NcDateTimePickerNative,
	},
	mixins: [
		readableDate,
	],
	props: {
		card: {
			type: Object,
			default: null,
		},
		canEdit: {
			type: Boolean,
			default: false,
		},
		saveShortcut: {
			type: Function,
			default: null,
		},
	},
	emits: ['input', 'applyDateShortcut'],
	data() {
		return {
			shortcutReferenceDate: new Date(),
			applyingShortcut: false,
		}
	},
	computed: {
		duedate: {
			get() {
				return this.card?.duedate ? new Date(this.card.duedate) : null
			},
			set(val) {
				if (!this.isValidDate(val)) {
					return
				}
				this.$emit('input', val ? new Date(val) : null)
			},
		},

		reminderOptions() {
			const stored = useSettingsStore().configByKey('dateShortcuts')
			const now = this.shortcutReferenceDate
			return dateShortcutsFor(stored)
				.filter(preset => isDateShortcutAvailable(preset, now))
				.map(preset => ({
					key: preset.id,
					preset,
					label: isDefaultDateShortcut(preset) ? this.defaultShortcutLabel(preset, now) : dateShortcutName(preset, t),
				}))
		},
	},
	mounted() {
		const settings = useSettingsStore()
		if (settings.configByKey('dateShortcuts') === undefined) {
			settings.loadConfig().catch(error => console.error('Error while loading date shortcuts', error))
		}
	},
	methods: {
		...mapActions(useCardStore, {
			changeCardDoneStatusInStore: 'changeCardDoneStatus',
			archiveUnarchiveCardInStore: 'archiveUnarchiveCard',
		}),
		initDate() {
			if (this.duedate === null) {
				// We initialize empty dates with a time once clicked to make picking a day easier
				const now = new Date()
				now.setDate(now.getDate() + 1)
				now.setHours(8)
				now.setMinutes(0)
				now.setMilliseconds(0)
				this.duedate = now
			}
		},
		removeDue() {
			this.duedate = null
		},
		async selectShortcut({ preset }) {
			const now = new Date()
			if (!isDateShortcutAvailable(preset, now)) return

			this.applyingShortcut = true
			try {
				const dates = resolveDateShortcut(preset, this.card, now)
				if (dates && this.saveShortcut) {
					await this.saveShortcut(dates)
				} else if (dates) {
					this.$emit('applyDateShortcut', dates)
				}
			} catch {
				showError(t('deck', 'Could not apply the date shortcut.'))
			} finally {
				this.applyingShortcut = false
			}
		},
		defaultShortcutLabel(preset, now) {
			const { date, time } = dateShortcutBoundary(preset.end, now)
			const timestamp = moment(date + 'T' + time)
			const timeLocale = timestamp.format('ddd LT')
			switch (preset.id) {
			case 'laterToday':
				return t('deck', 'Later today – {timeLocale}', { timeLocale: timestamp.format('LT') })
			case 'tomorrow':
				return t('deck', 'Tomorrow – {timeLocale}', { timeLocale })
			case 'thisWeekend':
				return t('deck', 'This weekend – {timeLocale}', { timeLocale })
			case 'nextWeek':
				return t('deck', 'Next week – {timeLocale}', { timeLocale })
			}
		},
		changeCardDoneStatus() {
			this.changeCardDoneStatusInStore({ ...this.card, done: !this.card.done })
		},
		archiveUnarchiveCard() {
			this.archiveUnarchiveCardInStore({ ...this.card, archived: !this.card.archived })
		},
	},
})
</script>
<style scoped lang="scss">
.done-info {
	flex-grow: 1;
}

.done-info--duedate,
.done-info--done {
	display: flex;
	&.dimmed {
		color: var(--color-text-maxcontrast);
	}
}

.completed-button {
	margin-inline-start: auto;
}

.due-actions {
	display: flex;
	align-items: flex-start;
}
</style>
