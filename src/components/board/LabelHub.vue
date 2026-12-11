<!--
  - SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<NcDialog open
		:name="t('deck', 'Tag settings')"
		size="large"
		@update:open="close">
		<div class="label-hub">
			<p v-if="error" class="label-hub__error" role="alert">
				{{ error }}
			</p>
			<section v-for="section in sections" :key="section.id" class="label-hub__section">
				<h3>{{ section.title }}</h3>
				<p v-if="section.id === 'personal'">
					{{ t('deck', 'Choose personal tags when tagging cards or add them to a board here.') }}
				</p>
				<label v-else-if="section.id === 'board'" class="label-hub__board-picker">
					{{ t('deck', 'Board') }}
					<select v-model="selectedBoardId" :disabled="saving || boards.length === 0" @change="changeBoard">
						<option v-for="board in boards" :key="board.id" :value="board.id">
							{{ board.title }}
						</option>
					</select>
				</label>
				<label v-else-if="stacks.length" class="label-hub__board-picker">
					{{ t('deck', 'List') }}
					<select v-model="selectedStackId" :disabled="saving || loadingBoard" @change="resetForm">
						<option v-for="stack in stacks" :key="stack.id" :value="stack.id">
							{{ stack.title }}
						</option>
					</select>
				</label>

				<NcLoadingIcon v-if="section.loading" />
				<template v-else>
					<ul v-if="section.labels.length" class="label-hub__rows">
						<li v-for="label in section.labels" :key="label.id" class="label-hub__row">
							<LabelEditor v-if="draft?.scope === section.id && draft.id === label.id"
								:label="label"
								:disabled="saving"
								@save="saveLabel(section.id, $event)"
								@cancel="resetForm" />
							<template v-else>
								<span class="label-hub__chip" :style="labelStyle(label)" dir="auto">{{ label.title }}</span>
								<span v-if="section.id === 'board' && boardDetails.links[label.id]" class="label-hub__status">
									{{ t('deck', 'Linked to a personal tag') }}
								</span>
								<div v-if="section.canManage" class="label-hub__actions">
									<NcButton v-if="section.id === 'personal' && boardDetails?.canManage"
										variant="tertiary"
										:disabled="saving || linkedPersonalIds.includes(label.id)"
										@click="addToBoard(label)">
										{{ linkedPersonalIds.includes(label.id) ? t('deck', 'On this board') : t('deck', 'Add to board') }}
									</NcButton>
									<NcActions :aria-label="t('deck', 'Edit or delete {tag}', { tag: label.title })" :disabled="saving">
										<NcActionButton icon="icon-rename" @click="startEdit(section.id, label)">
											{{ t('deck', 'Edit') }}
										</NcActionButton>
										<NcActionButton icon="icon-delete" @click="confirmDelete(section.id, label)">
											{{ t('deck', 'Delete') }}
										</NcActionButton>
									</NcActions>
								</div>
							</template>
						</li>
					</ul>
					<p v-else class="label-hub__status">
						{{ section.emptyText }}
					</p>
					<p v-if="section.id === 'board' && boardDetails && !boardDetails.canManage" class="label-hub__status">
						{{ t('deck', 'Tags on this board are read-only.') }}
					</p>
					<LabelEditor v-if="draft?.scope === section.id && draft.id === null"
						:label="draft"
						:disabled="saving"
						@save="saveLabel(section.id, $event)"
						@cancel="resetForm" />
					<NcButton v-else-if="section.canManage" :disabled="saving" @click="startEdit(section.id)">
						{{ t('deck', 'Add a new tag') }}
					</NcButton>
				</template>
			</section>
			<div v-if="pendingDelete"
				class="label-hub__confirm"
				role="group"
				:aria-label="t('deck', 'Delete tag')">
				<p v-if="pendingDelete.scope === 'personal'">
					{{ t('deck', 'Delete the personal tag {tag}? Existing board tags and card assignments are kept.', { tag: pendingDelete.label.title }) }}
				</p>
				<p v-else-if="pendingDelete.scope === 'stack'">
					{{ t('deck', 'Delete {tag} from this list and its cards?', { tag: pendingDelete.label.title }) }}
				</p>
				<p v-else>
					{{ t('deck', 'Delete {tag} from this board and its cards?', { tag: pendingDelete.label.title }) }}
				</p>
				<NcButton variant="error" :disabled="saving" @click="deleteLabel">
					{{ t('deck', 'Delete') }}
				</NcButton>
				<NcButton :disabled="saving" @click="resetForm">
					{{ t('deck', 'Cancel') }}
				</NcButton>
			</div>
		</div>
	</NcDialog>
</template>

<script>
import { NcActionButton, NcActions, NcButton, NcDialog, NcLoadingIcon } from '@nextcloud/vue'
import { mapActions, mapState } from 'pinia'
import LabelEditor from './LabelEditor.vue'
import labelStyle from '../../mixins/labelStyle.js'
import { BoardApi } from '../../services/BoardApi.js'
import { labelApi, labelErrorMessage } from '../../services/LabelApi.js'
import { useBoardStore } from '../../stores/board.js'

const boardApi = new BoardApi()

export default {
	name: 'LabelHub',
	components: { LabelEditor, NcActionButton, NcActions, NcButton, NcDialog, NcLoadingIcon },
	mixins: [labelStyle],
	props: {
		boardId: {
			type: Number,
			required: true,
		},
	},
	emits: ['close'],
	data() {
		return {
			selectedBoardId: this.boardId,
			selectedStackId: null,
			boardDetails: null,
			loadingBoard: false,
			loadingPersonal: true,
			saving: false,
			error: '',
			draft: null,
			pendingDelete: null,
		}
	},
	computed: {
		...mapState(useBoardStore, {
			personalLabels: 'personalLabels',
			allBoards: 'boards',
			currentBoard: 'currentBoard',
		}),
		boards() {
			return Object.values(this.allBoards)
				.filter(board => !board.deletedAt)
				.sort((a, b) => a.title.localeCompare(b.title))
		},
		linkedPersonalIds() {
			return Object.values(this.boardDetails?.links ?? {})
		},
		stacks() {
			return [...(this.boardDetails?.stacks ?? [])].sort((a, b) => a.order - b.order)
		},
		sections() {
			const sortLabels = (labels) => [...labels].sort((a, b) => a.title.localeCompare(b.title))
			const labels = this.boardDetails?.labels ?? []
			return [
				{
					id: 'personal',
					title: t('deck', 'Personal tags'),
					emptyText: t('deck', 'No personal tags yet.'),
					labels: sortLabels(this.personalLabels),
					loading: this.loadingPersonal,
					canManage: true,
				},
				{
					id: 'board',
					title: t('deck', 'Board tags'),
					emptyText: t('deck', 'No tags on this board.'),
					labels: sortLabels(labels.filter(label => label.stackId == null)),
					loading: this.loadingBoard,
					canManage: this.boardDetails?.canManage,
				},
				{
					id: 'stack',
					title: t('deck', 'List tags'),
					emptyText: this.stacks.length ? t('deck', 'No tags in this list.') : t('deck', 'Create a list to add list tags.'),
					labels: sortLabels(labels.filter(label => label.stackId === this.selectedStackId)),
					loading: this.loadingBoard,
					canManage: this.boardDetails?.canManage && this.selectedStackId !== null,
				},
			]
		},
	},
	mounted() {
		this.loadPersonal()
		this.loadBoard()
	},
	methods: {
		...mapActions(useBoardStore, ['loadPersonalLabels', 'applyBoardLabelSnapshot']),
		close(open) {
			if (!open) this.$emit('close')
		},
		async loadPersonal() {
			try {
				await this.loadPersonalLabels(true)
			} catch {
				this.error = t('deck', 'Could not load personal tags.')
			} finally {
				this.loadingPersonal = false
			}
		},
		async loadBoard() {
			this.loadingBoard = true
			const boardId = this.selectedBoardId
			try {
				const details = await labelApi.board(boardId)
				if (boardId === this.selectedBoardId) {
					this.boardDetails = details
					if (!this.stacks.some(stack => stack.id === this.selectedStackId)) this.selectedStackId = this.stacks[0]?.id ?? null
				}
			} catch {
				if (boardId === this.selectedBoardId) this.error = t('deck', 'Could not load board tags.')
			} finally {
				if (boardId === this.selectedBoardId) this.loadingBoard = false
			}
		},
		changeBoard() {
			this.boardDetails = null
			this.selectedStackId = null
			this.error = ''
			this.resetForm()
			this.loadBoard()
		},
		startEdit(scope, label = { id: null, title: '', color: '317CCC' }) {
			this.pendingDelete = null
			this.draft = { scope, ...label }
			this.error = ''
		},
		confirmDelete(scope, label) {
			this.draft = null
			this.pendingDelete = { scope, label }
			this.error = ''
		},
		resetForm() {
			this.draft = null
			this.pendingDelete = null
		},
		async saveLabel(scope, label) {
			const personal = scope === 'personal'
			await this.save(async () => {
				if (personal) {
					await (label.id === null ? labelApi.createPersonal(label) : labelApi.updatePersonal(label))
				} else if (label.id === null) {
					await boardApi.createLabel({ ...label, boardId: this.selectedBoardId, stackId: scope === 'stack' ? this.selectedStackId : null })
				} else {
					await boardApi.updateLabel(label)
				}
			}, personal)
		},
		async deleteLabel() {
			const { scope, label } = this.pendingDelete
			const personal = scope === 'personal'
			await this.save(() => personal ? labelApi.deletePersonal(label.id) : boardApi.deleteLabel(label.id), personal)
		},
		async addToBoard(label) {
			await this.save(() => labelApi.applyPersonal(this.selectedBoardId, label.id))
		},
		async save(operation, personal = false) {
			this.saving = true
			this.error = ''
			try {
				await operation()
				this.resetForm()
				const boardId = this.currentBoard?.id
				await Promise.all([this.loadBoard(), personal ? this.loadPersonal() : null])
				if (boardId && (personal || boardId === this.selectedBoardId)) {
					const details = boardId === this.selectedBoardId ? this.boardDetails : await labelApi.board(boardId)
					if (details) this.applyBoardLabelSnapshot(boardId, details.labels)
				}
			} catch (error) {
				this.error = labelErrorMessage(error)
			} finally {
				this.saving = false
			}
		},
	},
}
</script>

<style scoped>
.label-hub {
	display: grid;
	gap: 16px;
	padding-block: 4px 16px;
}

.label-hub__section {
	display: grid;
	gap: 8px;
	justify-items: start;
	min-width: 0;
}

.label-hub__section + .label-hub__section {
	border-top: 1px solid var(--color-border);
	padding-top: 12px;
}

.label-hub__section h3,
.label-hub__section p {
	margin: 0;
}

.label-hub__board-picker,
.label-hub__row,
.label-hub__actions {
	display: flex;
	align-items: center;
	gap: 8px;
}

.label-hub__board-picker select {
	max-width: min(60vw, 320px);
}

.label-hub__rows,
.label-hub__row {
	width: 100%;
	min-width: 0;
}

.label-hub__row {
	flex-wrap: wrap;
	min-height: var(--default-clickable-area);
}

.label-hub__actions {
	margin-inline-start: auto;
}

.label-hub__chip {
	display: inline-block;
	border-radius: var(--border-radius-pill);
	padding: 2px 10px;
	overflow-wrap: anywhere;
}

.label-hub__status {
	color: var(--color-text-maxcontrast);
}

.label-hub__error {
	color: var(--color-error-text);
}

.label-hub__confirm {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 8px;
	padding: 8px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius);
}

.label-hub__confirm p {
	flex: 1 1 100%;
	margin: 0;
}
</style>
