<!--
  - SPDX-FileCopyrightText: 2023 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="selector-wrapper" :aria-label="t('deck', 'Assign a tag to this card…')" data-test="tag-selector">
		<div class="selector-wrapper--icon">
			<TagMultiple :size="20" />
		</div>
		<NcSelect :model-value="assignedLabels"
			class="selector-wrapper--selector"
			:keep-open="true"
			:multiple="true"
			:disabled="disabled || addingPersonalTag"
			:options="labelsSorted"
			:aria-label-combobox="t('deck', 'Assign a tag to this card…')"
			:placeholder="t('deck', 'Select or create a tag…')"
			:taggable="boardId !== null"
			:close-on-select="false"
			label="title"
			track-by="id"
			tag-position="bottom"
			@option:selected="onSelect"
			@option:deselected="onRemove"
			@option:created="onNewTag">
			<template #option="scope">
				<div v-if="!scope?.isTag" :style="{ backgroundColor: '#' + scope.color, color: textColor(scope.color)}" class="tag">
					{{ scope.title }}
				</div>
				<span v-if="scope.personalLabelId" class="personal-tag">{{ t('deck', 'Personal tag') }}</span>
				<span v-else-if="scope.stackId != null" class="personal-tag">{{ t('deck', 'List tag') }}</span>
				<div v-if="scope?.isTag">
					{{ t('deck', 'Create a new tag:') }} <div class="tag">
						{{ scope.label }}
					</div>
				</div>
			</template>
			<template #selected-option="scope">
				<div :style="{ backgroundColor: '#' + scope.color, color: textColor(scope.color)}" class="tag">
					{{ scope.title }}
				</div>
			</template>
		</NcSelect>
	</div>
</template>

<script>
import { NcSelect } from '@nextcloud/vue'
import { showError } from '@nextcloud/dialogs'
import { mapActions, mapState } from 'pinia'
import { labelAppliesToStack } from '../../helpers/labelScope.js'
import { labelApi, labelErrorMessage } from '../../services/LabelApi.js'
import { useBoardStore } from '../../stores/board.js'
import Color from '../../mixins/color.js'
import TagMultiple from 'vue-material-design-icons/TagMultipleOutline.vue'

export default {
	name: 'TagSelector',
	components: { TagMultiple, NcSelect },
	mixins: [Color],
	props: {
		card: {
			type: Object,
			default: null,
		},
		labels: {
			type: Array,
			default: () => [],
		},
		boardId: {
			type: Number,
			default: null,
		},
		stackId: {
			type: Number,
			default: null,
		},
		disabled: {
			type: Boolean,
			default: false,
		},
	},
	emits: ['select', 'remove', 'newtag'],
	data() {
		return { addingPersonalTag: false }
	},
	computed: {
		...mapState(useBoardStore, ['personalLabels']),
		activeStackId() {
			return this.stackId ?? this.card.stackId ?? null
		},
		labelsSorted() {
			const assignedIds = new Set(this.card.labels.map(label => label.id))
			const available = this.labels.filter(label => labelAppliesToStack(label, this.activeStackId) && !assignedIds.has(label.id))
			if (this.boardId !== null) {
				const boardNames = new Set(this.labels.filter(label => label.stackId == null).map(label => label.title.toLocaleLowerCase()))
				available.push(...this.personalLabels
					.filter(label => !boardNames.has(label.title.toLocaleLowerCase()))
					.map(label => ({ ...label, id: 'personal-' + label.id, personalLabelId: label.id })))
			}
			return available.sort((a, b) => a.title.localeCompare(b.title))
		},
		assignedLabels() {
			return this.card.labels.filter(label => labelAppliesToStack(label, this.activeStackId)).sort((a, b) => a.title.localeCompare(b.title))
		},
	},
	watch: {
		boardId: {
			immediate: true,
			async handler(id) {
				if (id === null) return
				try {
					await this.loadPersonalLabels()
				} catch {
					showError(t('deck', 'Could not load personal tags.'))
				}
			},
		},
	},
	methods: {
		...mapActions(useBoardStore, ['loadPersonalLabels']),
		async onSelect(options) {
			const assignedIds = new Set(this.card.labels.map(label => label.id))
			const label = options.find(option => !assignedIds.has(option.id) && option.id && option.color)
			if (!label || this.addingPersonalTag) return
			if (!label.personalLabelId) {
				this.$emit('select', label)
				return
			}

			const boardId = this.boardId
			const card = this.card
			this.addingPersonalTag = true
			try {
				const projection = await labelApi.applyPersonal(boardId, label.personalLabelId)
				if (this.boardId === boardId && this.card.id === card.id) this.$emit('select', projection)
			} catch (error) {
				showError(labelErrorMessage(error))
			} finally {
				this.addingPersonalTag = false
			}
		},
		onRemove(removedLabel) {
			this.$emit('remove', removedLabel)
		},
		async onNewTag(option) {
			this.$emit('newtag', option.title)
		},
	},
}
</script>

<style lang="scss" scoped>
@use '../../css/selector.scss';

.v-select:deep(.vs__selected) {
	padding-inline-start: 0 !important;
}

.tag {
	flex-grow: 0;
	flex-shrink: 1;
	overflow: hidden;
	padding: 3px 12px;
	display: inline-block;
	border-radius: var(--border-radius-pill);
	margin-inline-end: 3px;
	white-space: nowrap;
	text-overflow: ellipsis;
}

.personal-tag {
	color: var(--color-text-maxcontrast);
	font-size: 0.9em;
}

</style>
