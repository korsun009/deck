<!--
  - SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="auto-archive-settings">
		<p>{{ t('deck', 'Your rules apply to completed cards on local boards you can edit, including shared boards. On a shared board, other editors can set their own rules.') }}</p>
		<p>{{ t('deck', 'A card rule takes priority over its list rule, then the board rule, then your personal default. An Off override disables your automatic archive rule for that scope. A more specific rule can enable it again.') }}</p>
		<h3>{{ t('deck', 'Personal default') }}</h3>
		<ArchiveRuleEditor scope="user" />

		<h3>{{ t('deck', 'Configured overrides') }}</h3>
		<p>{{ t('deck', 'Choose Automatic archive rule in a board, list, or card menu to add an override. Turn off the card rule before restoring a completed card that would otherwise be archived again.') }}</p>
		<NcLoadingIcon v-if="loading" />
		<p v-else-if="error" role="alert">
			{{ t('deck', 'Could not load the automatic archive overrides.') }}
		</p>
		<p v-else-if="!overrides.length">
			{{ t('deck', 'No overrides configured.') }}
		</p>
		<template v-else>
			<section v-for="group in overrideGroups" :key="group.scope">
				<h4>{{ scopeLabel(group.scope) }}</h4>
				<ul>
					<li v-for="override in group.rules" :key="override.id">
						<NcButton variant="tertiary" @click="selected = override">
							<span dir="auto">{{ [override.boardTitle, override.stackTitle, override.title].filter(Boolean).join(' / ') }}</span>
							<span> · {{ ruleLabel(override.rule) }}</span>
						</NcButton>
					</li>
				</ul>
			</section>
		</template>
		<ArchiveRuleEditor v-if="selected"
			:key="selected.scope + ':' + selected.id"
			:scope="selected.scope"
			:entity-id="selected.id"
			@saved="reload" />
	</div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'
import { translate as t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import { listArchiveRules } from '../../services/CompletedArchiveApi.js'
import ArchiveRuleEditor from './ArchiveRuleEditor.vue'
import { ruleLabel, scopeLabel } from './archiveLabels.js'

const loading = ref(true)
const error = ref(false)
const selected = ref(null)
const overrides = ref([])
const overrideGroups = computed(() => ['board', 'stack', 'card']
	.map(scope => ({ scope, rules: overrides.value.filter(rule => rule.scope === scope) }))
	.filter(group => group.rules.length))

/**
 *
 */
async function reload() {
	error.value = false
	try {
		overrides.value = (await listArchiveRules()).overrides
	} catch {
		error.value = true
	} finally {
		loading.value = false
	}
}

onMounted(reload)
</script>

<style scoped>
.auto-archive-settings {
	display: grid;
	gap: 8px;
}

.auto-archive-settings h3 {
	margin-block-start: 16px;
}
</style>
