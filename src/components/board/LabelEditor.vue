<!--
  - SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<form class="label-editor" @submit.prevent="save">
		<NcColorPicker v-model="color"
			:advanced-fields="true"
			:disabled="disabled">
			<NcButton type="button" :aria-label="t('deck', 'Tag color')" :style="{ color }">
				<template #icon>
					<CircleIcon :size="22" decorative />
				</template>
			</NcButton>
		</NcColorPicker>
		<NcTextField v-model="title"
			:label="t('deck', 'Tag name')"
			:disabled="disabled"
			:maxlength="100"
			required />
		<NcButton type="submit"
			variant="primary"
			:disabled="disabled || !title.trim()">
			{{ t('deck', 'Save') }}
		</NcButton>
		<NcButton type="button" :disabled="disabled" @click="$emit('cancel')">
			{{ t('deck', 'Cancel') }}
		</NcButton>
	</form>
</template>

<script>
import { NcButton, NcColorPicker, NcTextField } from '@nextcloud/vue'
import CircleIcon from 'vue-material-design-icons/Circle.vue'

export default {
	name: 'LabelEditor',
	components: { NcButton, NcColorPicker, NcTextField, CircleIcon },
	props: {
		label: {
			type: Object,
			required: true,
		},
		disabled: {
			type: Boolean,
			default: false,
		},
	},
	emits: ['save', 'cancel'],
	data() {
		return {
			title: this.label.title,
			color: '#' + this.label.color,
		}
	},
	methods: {
		save() {
			if (!this.disabled && this.title.trim()) {
				this.$emit('save', {
					id: this.label.id,
					title: this.title.trim(),
					color: this.color.slice(1, 7),
				})
			}
		},
	},
}
</script>

<style scoped>
.label-editor {
	display: flex;
	align-items: center;
	flex-wrap: wrap;
	gap: 8px;
}

.label-editor :deep(.input-field) {
	flex: 1 1 12em;
}
</style>
