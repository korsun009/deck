<!--
  - SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<NcLoadingIcon v-if="loading" />
	<p v-else-if="!record" role="alert">
		{{ t('deck', 'Could not load the automatic archive rule.') }}
	</p>
	<form v-else class="archive-rule" @submit.prevent="save">
		<p v-if="record.title" class="archive-rule__heading" dir="auto">
			{{ record.title }}
		</p>
		<p aria-live="polite">
			{{ t('deck', 'Current rule: {source} · {schedule}', {
				source: scopeLabel(record.effective.scope),
				schedule: ruleLabel(record.effective),
			}) }}
		</p>
		<div class="archive-rule__fields">
			<label>
				{{ t('deck', 'Rule') }}
				<select v-model="mode" :disabled="saving">
					<option v-if="scope !== 'user'" value="inherit">{{ t('deck', 'Inherit rule') }}</option>
					<option value="off">{{ t('deck', 'Off') }}</option>
					<option value="after">{{ t('deck', 'Archive after completion') }}</option>
				</select>
			</label>
			<template v-if="mode === 'after'">
				<label>
					{{ t('deck', 'Delay') }}
					<input v-model.number="delay"
						type="number"
						required
						min="1"
						:max="maxDelay"
						:disabled="saving">
				</label>
				<label>
					{{ t('deck', 'Unit') }}
					<select v-model="unit" :disabled="saving">
						<option value="days">{{ t('deck', 'Days') }}</option>
						<option value="hours">{{ t('deck', 'Hours') }}</option>
					</select>
				</label>
			</template>
		</div>
		<p v-if="mode === 'after'">
			{{ t('deck', 'The delay starts on the completion date. Older completed cards may be archived at the next background check.') }}
		</p>
		<p v-if="error" role="alert">
			{{ t('deck', 'Could not save the automatic archive rule.') }}
		</p>
		<NcButton variant="primary" type="submit" :disabled="saving || !isDirty">
			{{ t('deck', 'Save rule') }}
		</NcButton>
	</form>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'
import { translate as t } from '@nextcloud/l10n'
import { showSuccess } from '@nextcloud/dialogs'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import { loadArchiveRule, saveArchiveRule } from '../../services/CompletedArchiveApi.js'
import { ruleLabel, scopeLabel } from './archiveLabels.js'

const { scope, entityId } = defineProps({
	scope: { type: String, required: true },
	entityId: { type: Number, default: 0 },
})
const emit = defineEmits(['saved'])

const record = ref(null)
const mode = ref('off')
const delay = ref(7)
const unit = ref('days')
const loading = ref(true)
const saving = ref(false)
const error = ref(false)
const maxDelay = computed(() => unit.value === 'days' ? 3650 : 87600)
const delayHours = computed(() => mode.value === 'after' ? delay.value * (unit.value === 'days' ? 24 : 1) : null)
const isDirty = computed(() => mode.value !== record.value?.rule.mode || delayHours.value !== record.value?.rule.delayHours)

/**
 *
 * @param result
 */
function assign(result) {
	record.value = result
	mode.value = result.rule.mode
	if (result.rule.delayHours) {
		unit.value = result.rule.delayHours % 24 === 0 ? 'days' : 'hours'
		delay.value = result.rule.delayHours / (unit.value === 'days' ? 24 : 1)
	}
}

onMounted(async () => {
	try {
		assign(await loadArchiveRule(scope, entityId))
	} catch (error) {
		console.error('Failed to load the automatic archive rule', error)
	} finally {
		loading.value = false
	}
})

/**
 *
 */
async function save() {
	saving.value = true
	error.value = false
	try {
		assign(await saveArchiveRule(scope, entityId, { mode: mode.value, delayHours: delayHours.value }))
		showSuccess(t('deck', 'Automatic archive rule saved'))
		emit('saved')
	} catch {
		error.value = true
	} finally {
		saving.value = false
	}
}
</script>

<style scoped>
.archive-rule {
	display: grid;
	gap: 8px;
}

.archive-rule__heading {
	font-weight: bold;
	overflow-wrap: anywhere;
}

.archive-rule__fields {
	display: flex;
	flex-wrap: wrap;
	gap: 8px 16px;
}

.archive-rule__fields label {
	display: flex;
	flex-direction: column;
}

.archive-rule__fields input {
	inline-size: 7em;
}
</style>
