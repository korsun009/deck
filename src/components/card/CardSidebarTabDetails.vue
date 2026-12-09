<!--
  - SPDX-FileCopyrightText: 2020 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<div v-if="card && copiedCard">
		<TagSelector :card="card"
			:labels="currentBoard.labels"
			:board-id="canEdit && canManage && !currentBoard.archived && !card.archived ? currentBoard.id : null"
			:disabled="!canEdit"
			@select="addLabelToCard"
			@remove="removeLabelFromCard"
			@newtag="addLabelToBoardAndCard" />

		<AssignmentSelector :card="card"
			:assignables="assignables"
			:can-edit="canEdit"
			@select="assignUserToCard"
			@remove="removeUserFromCard" />

		<StartDateSelector v-if="!usePeriodPicker"
			:card="card"
			:can-edit="canEdit"
			:allow-completed-schedule="allowCompletedSchedule"
			@input="updateStartDate" />

		<DueDateSelector :card="card"
			:can-edit="canEdit"
			:allow-completed-schedule="allowCompletedSchedule"
			@input="updateCardDue">
			<template v-if="usePeriodPicker" #picker>
				<CardPeriodPicker :key="card.id" :card="card" :save-dates="savePeriod" />
			</template>
		</DueDateSelector>

		<DependentCardsSelector :card="card"
			:can-edit="canEdit"
			@select="assignDependentCard"
			@remove="removeDependentCard" />

		<div v-if="projectsEnabled" class="section-wrapper">
			<NcCollectionList v-if="card.id"
				:id="`${card.id}`"
				:name="card.title"
				type="deck-card" />
		</div>

		<Description :key="card.id"
			:card="card"
			:can-edit="canEdit"
			show-attachments
			@change="descriptionChanged" />
	</div>
</template>

<script>
import { mapActions, mapState } from 'pinia'
import moment from '@nextcloud/moment'
import { loadState } from '@nextcloud/initial-state'

import { NcCollectionList } from '@nextcloud/vue'
import Color from '../../mixins/color.js'
import {
	getLocale,
} from '@nextcloud/l10n'
import Description from './Description.vue'
import TagSelector from './TagSelector.vue'
import AssignmentSelector from './AssignmentSelector.vue'
import DueDateSelector from './DueDateSelector.vue'
import StartDateSelector from './StartDateSelector.vue'
import CardPeriodPicker from './CardPeriodPicker.vue'
import DependentCardsSelector from './DependentCardsSelector.vue'
import { useCardStore } from '../../stores/card.js'
import { useBoardStore } from '../../stores/board.js'
import { useSettingsStore } from '../../stores/settings.js'

export default {
	name: 'CardSidebarTabDetails',
	components: {
		DependentCardsSelector,
		DueDateSelector,
		StartDateSelector,
		CardPeriodPicker,
		AssignmentSelector,
		TagSelector,
		Description,
		NcCollectionList,
	},
	mixins: [Color],
	props: {
		card: {
			type: Object,
			default: null,
		},
		allowCompletedSchedule: Boolean,
	},
	data() {
		return {
			addedLabelToCard: null,
			copiedCard: null,
			locale: getLocale(),
			projectsEnabled: loadState('core', 'projects_enabled', false),
		}
	},
	computed: {
		...mapState(useBoardStore, ['currentBoard', 'canEdit', 'canManage', 'assignables']),
		usePeriodPicker() {
			return useSettingsStore().configByKey('periodDatePicker') === true
				&& this.canEdit && (!this.card.done || this.allowCompletedSchedule) && !this.card.archived
		},
		cardDetailsInModal: {
			get() {
				return useSettingsStore().configByKey('cardDetailsInModal')
			},
			set(newValue) {
				useSettingsStore().setConfig({ cardDetailsInModal: newValue })
			},
		},
		labelsSorted() {
			return [...this.currentBoard.labels].sort((a, b) => (a.title < b.title) ? -1 : 1)
		},
	},
	watch: {
		card() {
			this.initialize()
		},
	},
	mounted() {
		this.initialize()
	},
	methods: {
		...mapActions(useBoardStore, ['addLabelToCurrentBoardAndCard']),
		...mapActions(useCardStore, {
			assignCardToUserInStore: 'assignCardToUser',
			removeUserFromCardInStore: 'removeUserFromCard',
			updateCardDueInStore: 'updateCardDue',
			updateCardStartDateInStore: 'updateCardStartDate',
			updateCardDatesInStore: 'updateCardDates',
			rescheduleCardInStore: 'rescheduleCard',
			addLabelInStore: 'addLabel',
			removeLabelInStore: 'removeLabel',
			assignDependentCardInStore: 'assignDependentCard',
			removeDependentCardInStore: 'removeDependentCard',
		}),
		async descriptionChanged(newDesc) {
			if (newDesc === this.copiedCard.description) {
				return
			}
			this.copiedCard.description = newDesc
		},
		async initialize() {
			if (!this.card) {
				return
			}

			this.copiedCard = JSON.parse(JSON.stringify(this.card))
			localStorage.setItem('deck.selectedBoardId', this.currentBoard.id)
			localStorage.setItem('deck.selectedStackId', this.card.stackId)
		},

		assignUserToCard(user) {
			this.assignCardToUserInStore({
				card: this.copiedCard,
				assignee: {
					userId: user.uid,
					type: user.type,
				},
			})
		},

		removeUserFromCard(user) {
			this.removeUserFromCardInStore({
				card: this.copiedCard,
				assignee: {
					userId: user.uid,
					type: user.type,
				},
			})
		},

		updateCardDue(val) {
			const card = {
				...this.card,
				duedate: val ? (new Date(val)).toISOString() : null,
			}
			return this.allowCompletedSchedule ? this.rescheduleCardInStore(card) : this.updateCardDueInStore(card)
		},

		updateStartDate(value) {
			const card = {
				...this.card,
				startdate: value ? new Date(value).toISOString() : null,
			}
			return this.allowCompletedSchedule ? this.rescheduleCardInStore(card) : this.updateCardStartDateInStore(card)
		},

		savePeriod(dates) {
			const card = { ...this.card, ...dates }
			return this.allowCompletedSchedule ? this.rescheduleCardInStore(card) : this.updateCardDatesInStore(card)
		},

		addLabelToCard(newLabel) {
			if (!this.currentBoard.labels.some(label => label.id === newLabel.id)) {
				this.currentBoard.labels.push(newLabel)
			}
			this.copiedCard.labels = [...this.card.labels, newLabel]
			const data = {
				card: this.copiedCard,
				labelId: newLabel.id,
				boardId: this.copiedCard.boardId,
			}
			this.addLabelInStore(data)
		},

		async addLabelToBoardAndCard(name) {
			await this.addLabelToCurrentBoardAndCard({
				card: this.copiedCard,
				newLabel: {
					title: name,
					color: this.randomColor(),
				},
			})
		},

		removeLabelFromCard(removedLabel) {
			this.copiedCard.labels = this.card.labels.filter(label => label.id !== removedLabel.id)

			const data = {
				card: this.copiedCard,
				labelId: removedLabel.id,
			}
			this.removeLabelInStore(data)
		},
		assignDependentCard(dependentCard) {
			if (!dependentCard?.id) {
				return
			}

			if (!Array.isArray(this.copiedCard.dependentCards)) {
				this.copiedCard.dependentCards = []
			}

			if (!this.copiedCard.dependentCards.includes(dependentCard.id)) {
				this.copiedCard.dependentCards.push(dependentCard.id)
			}

			this.assignDependentCardInStore({
				card: this.copiedCard,
				dependentCard,
			})
		},
		removeDependentCard(dependentCard) {
			const dependentCardId = dependentCard?.id
			if (!dependentCardId) {
				return
			}

			if (Array.isArray(this.copiedCard.dependentCards)) {
				this.copiedCard.dependentCards = this.copiedCard.dependentCards.filter((id) => id !== dependentCardId)
			}

			this.removeDependentCardInStore({
				card: this.copiedCard,
				dependentCardId,
			})
		},
		stringify(date) {
			return moment(date).locale(this.locale).format('LLL')
		},
		parse(value) {
			return moment(value).toDate()
		},
	},
}
</script>
<style lang="scss" scoped>
.section-wrapper {
	display: flex;
	max-width: 100%;
	margin-top: 10px;

	.section-label {
		background-position: 0px center;
		width: 28px;
		margin-inline-start: 9px;
		flex-shrink: 0;
	}

	.section-details {
		flex-grow: 1;
		display: flex;
		flex-wrap: wrap;

		.remove-due-button{
			margin-top: -2px;
			margin-inline-start: 6px;
		}
	}
}

.button-group {
	width: 100%;
	display: flex;

	button {
		width: 100%;
	}
}

.done {
	display: flex;
}

.tag {
	flex-grow: 0;
	flex-shrink: 1;
	overflow: hidden;
	padding: 0px 5px;
	border-radius: 15px;
	font-size: 85%;
	margin-inline-end: 3px;
}

.avatarLabel {
	padding: 6px
}

.section-details:deep(.multiselect__tags-wrap) {
	flex-wrap: wrap;
}

.avatar-list--readonly .avatardiv {
	margin-inline-end: 3px;
}

.avatarlist--inline {
	display: flex;
	align-items: center;
	margin-inline-end: 3px;
	.avatarLabel {
		padding: 0;
	}
}

.multiselect:deep(.multiselect__tags-wrap) {
	z-index: 2;
}

.multiselect.multiselect--active:deep(.multiselect__tags-wrap) {
	z-index: 0;
}
</style>
