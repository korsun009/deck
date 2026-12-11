<!--
  - SPDX-FileCopyrightText: 2023 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="modal-scroller">
		<div v-if="!creating && !created" id="modal-inner" :class="{ 'icon-loading': loading }">
			<h2>{{ t('deck', 'Create a new card') }}</h2>
			<input ref="cardTitleInput"
				v-model="card.title"
				type="text"
				class="card-title"
				:placeholder="t('deck', 'Card title')"
				:disabled="loading">

			<div class="destination">
				<div class="selector-wrapper">
					<div class="selector-wrapper--icon">
						<DeckIcon :size="20" />
					</div>
					<NcSelect v-model="selectedBoard"
						:placeholder="t('deck', 'Select a board')"
						:options="boards"
						:disabled="loading"
						label="title"
						class="selector-wrapper--selector multiselect-board"
						@option:selected="onSelectBoard">
						<template #selected-option="option">
							<span>
								<span :style="{ 'backgroundColor': '#' + option.color }" class="board-bullet" />
								<span data-cy="board-select-title">{{ option.title }}</span>
							</span>
						</template>
						<template #option="option">
							<span>
								<span :style="{ 'backgroundColor': '#' + option.color }" class="board-bullet" />
								<span data-cy="board-select-title">{{ option.title }}</span>
							</span>
						</template>
					</NcSelect>
				</div>

				<div class="selector-wrapper">
					<div class="selector-wrapper--icon">
						<FormatColumnsIcon :size="20" />
					</div>
					<NcSelect v-model="selectedStack"
						:placeholder="t('deck', 'Select a list')"
						:options="stacksFromBoard"
						:max-height="100"
						:disabled="loading || !selectedBoard"
						class="selector-wrapper--selector multiselect-list"
						label="title"
						@option:selected="onSelectStack" />
				</div>
			</div>

			<TagSelector :card="card"
				:labels="labels"
				:stack-id="selectedStack?.id ?? null"
				:board-id="selectedBoard?.permissions?.PERMISSION_MANAGE && !selectedBoard.archived ? selectedBoard.id : null"
				:disabled="loading || !selectedBoard"
				@select="onSelectLabel"
				@remove="onRemoveLabel"
				@newtag="addLabelToBoardAndCard" />

			<AssignmentSelector :card="card"
				:assignables="assignables"
				@select="onSelectUser"
				@remove="onRemoveUser" />

			<StartDateSelector v-if="!usePeriodPicker"
				:card="card"
				:can-edit="canEditDates"
				@input="updateStartDate" />

			<DueDateSelector :card="card"
				:can-edit="canEditDates"
				@input="updateCardDue"
				@apply-date-shortcut="savePeriod">
				<template v-if="usePeriodPicker" #picker>
					<CardPeriodPicker :card="card" :save-dates="savePeriod" />
				</template>
			</DueDateSelector>

			<Description :key="card.id"
				:card="card"
				@change="descriptionChanged" />

			<div class="modal-buttons">
				<NcButton @click="close">
					{{ t('deck', 'Cancel') }}
				</NcButton>
				<NcButton :disabled="loading || !isBoardAndStackChoosen"
					variant="primary"
					@click="createCard">
					{{ t('deck', 'Create card') }}
				</NcButton>
			</div>
		</div>
		<div v-else id="modal-inner">
			<NcEmptyContent v-if="creating">
				<template #icon>
					<NcLoadingIcon />
				</template>
				<template #name>
					{{ t('deck', 'Creating the new card …') }}
				</template>
			</NcEmptyContent>
			<NcEmptyContent v-else-if="created && showCreatedNotice">
				<template #icon>
					<CardPlusOutline />
				</template>
				<template #name>
					{{ t('deck', 'Card "{card}" was added to "{board}"', { card: card.title, board: selectedBoard.title }) }}
				</template>
				<template #action>
					<button class="primary" @click="openNewCard">
						{{ t('deck', 'Open card') }}
					</button>
					<button @click="close">
						{{ t('deck', 'Close') }}
					</button>
				</template>
			</NcEmptyContent>
		</div>
	</div>
</template>

<script>
import { generateUrl } from '@nextcloud/router'
import {
	NcButton,
	NcSelect,
	NcEmptyContent,
	NcLoadingIcon,
} from '@nextcloud/vue'
import axios from '@nextcloud/axios'
import { CardApi } from '../services/CardApi.js'
import Color from '../mixins/color.js'
import AssignmentSelector from '../components/card/AssignmentSelector.vue'
import TagSelector from '../components/card/TagSelector.vue'
import { BoardApi } from '../services/BoardApi.js'
import CardPeriodPicker from '../components/card/CardPeriodPicker.vue'
import DueDateSelector from '../components/card/DueDateSelector.vue'
import StartDateSelector from '../components/card/StartDateSelector.vue'
import Description from '../components/card/Description.vue'
import CardPlusOutline from 'vue-material-design-icons/CardPlusOutline.vue'
import FormatColumnsIcon from 'vue-material-design-icons/FormatColumns.vue'
import DeckIcon from '../components/icons/DeckIcon.vue'
import { showError } from '../helpers/errors.js'
import { labelAppliesToStack } from '../helpers/labelScope.js'
import { useSettingsStore } from '../stores/settings.js'

const cardApi = new CardApi()
const apiClient = new BoardApi()

export default {
	name: 'CreateNewCardCustomPicker',
	components: {
		DeckIcon,
		FormatColumnsIcon,
		CardPlusOutline,
		Description,
		CardPeriodPicker,
		DueDateSelector,
		StartDateSelector,
		TagSelector,
		AssignmentSelector,
		NcButton,
		NcSelect,
		NcEmptyContent,
		NcLoadingIcon,
	},
	mixins: [Color],
	props: {
		showCreatedNotice: {
			type: Boolean,
			default: false,
		},
		title: {
			type: String,
			default: '',
		},
		description: {
			type: String,
			default: '',
		},
		action: {
			type: String,
			default: t('deck', 'Create card'),
		},
	},
	emits: ['submit', 'cancel'],
	data() {
		return {
			card: {
				title: '',
				description: '',
				labels: [],
				assignedUsers: [],
				startdate: null,
				duedate: null,
			},
			boards: [],
			stacksFromBoard: [],
			labels: [],
			selectedUsers: [],
			loading: true,
			selectedStack: '',
			selectedBoard: '',
			selectedLabels: [],
			boardUsers: [],
			boardAcl: [],
			creating: false,
			created: false,
			newCard: {},
		}
	},
	computed: {
		canEditDates() {
			return !this.loading && !!this.selectedBoard
		},
		usePeriodPicker() {
			return useSettingsStore().configByKey('periodDatePicker') === true
		},
		isBoardAndStackChoosen() {
			return !(this.selectedBoard === '' || this.selectedStack === '')
		},
		assignables() {
			return [
				...this.boardUsers.map((user) => ({ ...user, type: 0 })),
				...this.boardAcl.filter((acl) => acl.type === 1 && typeof acl.participant === 'object').map((group) => ({ ...group.participant, type: 1 })),
				...this.boardAcl.filter((acl) => acl.type === 7 && typeof acl.participant === 'object').map((circle) => ({ ...circle.participant, type: 7 })),
			]
		},
	},
	watch: {
		selectedStack(stack) {
			this.card.labels = this.card.labels.filter(label => labelAppliesToStack(label, stack?.id ?? null))
		},
	},
	async beforeMount() {
		this.card.title = this.title
		this.card.description = this.description
		const settings = useSettingsStore()
		const loadSettings = settings.configByKey('periodDatePicker') === undefined
			? settings.loadConfig().catch(error => console.error('Could not load Deck settings', error))
			: null
		try {
			await Promise.all([this.fetchBoards(), loadSettings])
		} catch (error) {
			showError(error)
		} finally {
			this.loading = false
			this.$nextTick(() => this.$refs.cardTitleInput?.focus())
		}
	},
	methods: {
		async fetchBoards() {
			const response = await axios.get(generateUrl('/apps/deck/boards'))
			this.boards = response.data.filter((board) => {
				return board?.permissions?.PERMISSION_EDIT && !board?.archived && !board?.deletedAt
			})
			this.preSelectBoard()
		},
		async fetchBoardDetails(board) {
			try {
				const url = generateUrl('/apps/deck/boards/' + board.id)
				const response = await axios.get(url)
				this.stacksFromBoard = response.data.stacks
				this.labels = response.data.labels
				this.boardUsers = response.data.users
				this.boardAcl = response.data.acl
				this.preSelectStack()
			} catch (err) {
				return err
			}

		},
		close() {
			this.$emit('cancel')
		},
		async createCard() {
			this.creating = true

			try {
				const response = await cardApi.addCard({
					boardId: this.selectedBoard.id,
					stackId: this.selectedStack.id,
					title: this.card.title,
					description: this.card.description,
					startdate: this.card.startdate,
					duedate: this.card.duedate,
					labels: this.card.labels.map(label => label.id),
					users: this.card.assignedUsers.map(({ participant }) => {
						return {
							id: participant.uid,
							type: participant.type,
						}
					}),
				})
				this.newCard = response
				this.creating = false
				this.created = true
				this.emitSubmit(window.location.protocol + '//' + window.location.host + generateUrl('/apps/deck') + `/card/${this.newCard.id}`)
			} catch (e) {
				this.creating = false
				showError(e)
			}
		},
		emitSubmit(link) {
			this.$emit('submit', link)
			this.$el.dispatchEvent(new CustomEvent('submit', { bubbles: true, detail: link }))
		},
		onSelectLabel(label) {
			if (!label.id) return
			if (!this.labels.some(item => item.id === label.id)) this.labels.push(label)
			this.card.labels.push(label)
		},
		onRemoveLabel(removedLabel) {
			this.card.labels = this.card.labels.filter(label => label.id !== removedLabel.id)
		},
		onSelectUser(user) {
			this.card.assignedUsers.push({ participant: user })
		},
		onRemoveUser(removedUser) {
			this.card.assignedUsers = this.card.assignedUsers.filter(({ participant }) => participant.uid !== removedUser.uid || participant.type !== removedUser.type)
		},
		async addLabelToBoardAndCard(name) {
			const label = await apiClient.createLabel({
				title: name,
				color: this.randomColor(),
				boardId: this.selectedBoard.id,
			})
			this.card.labels.push(label)
			this.labels.push(label)
		},
		updateCardDue(value) {
			this.card.duedate = value?.toISOString() ?? null
		},
		updateStartDate(value) {
			this.card.startdate = value?.toISOString() ?? null
		},
		savePeriod({ startdate, duedate }) {
			this.card.startdate = startdate
			this.card.duedate = duedate
		},
		descriptionChanged(newValue) {
			this.card.description = newValue
		},
		openNewCard() {
			window.location = generateUrl('/apps/deck') + `#/board/${this.selectedBoard.id}/card/${this.newCard.id}`
		},
		preSelectBoard() {
			const selectedBoardId = Number(localStorage.getItem('deck.selectedBoardId'))
			const preSelectedBoard = this.boards.find(item => item.id === selectedBoardId)

			if (preSelectedBoard) {
				this.selectedBoard = preSelectedBoard
				this.onSelectBoard(preSelectedBoard)
			}
		},
		preSelectStack() {
			const selectedStackId = Number(localStorage.getItem('deck.selectedStackId'))
			const preSelectedStack = this.stacksFromBoard.find(item => item.id === selectedStackId)

			if (preSelectedStack) {
				this.selectedStack = preSelectedStack
			}
		},
		async onSelectBoard(board) {
			localStorage.setItem('deck.selectedBoardId', board.id)
			this.selectedStack = ''
			this.labels = []
			this.card.labels = []
			await this.fetchBoardDetails(board)
		},
		onSelectStack(stack) {
			localStorage.setItem('deck.selectedStackId', stack.id)
		},
	},

}
</script>

<style lang="scss" scoped>
@use '../css/selector.scss';

.modal-scroller {
	box-sizing: border-box;
	overflow: auto;
	max-height: calc(80vh - 40px);
	width: 100%;
	min-width: 0;
	padding: 12px;
}

#modal-inner {
	width: auto;
	margin-inline: 10px;
}

h2 {
	text-align: center;
}

.card-title {
	box-sizing: border-box;
	width: 100%;
	min-width: 0;
}

.board-bullet {
	display: inline-block;
	width: 12px;
	height: 12px;
	border: none;
	border-radius: 50%;
	cursor: pointer;
}

.modal-buttons {
	display: flex;
	flex-wrap: wrap;
	justify-content: flex-end;
	position: sticky;
	bottom: 0;
	z-index: 10100;
	gap: 12px;
}

.empty-content {
	margin-top: 5vh !important;

	&:deep(h2) {
		margin-bottom: 5vh;
	}
}

.destination {
	display: grid;
	grid-template-columns: repeat(auto-fit, minmax(min(100%, 210px), 1fr));
	column-gap: 12px;
}

.modal-scroller :deep(.selector-wrapper--selector),
.modal-scroller :deep(.selector-wrapper--content) {
	min-width: 0;
}

.modal-scroller :deep(.selector-wrapper--content) {
	flex-wrap: wrap;
}
</style>
