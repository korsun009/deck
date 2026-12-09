<!--
  - SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="auto-archive-settings">
		<p>{{ t('deck', 'Your rules apply to completed cards on local boards you can edit, including shared boards. On a shared board, other editors can set their own rules.') }}</p>
		<p>{{ t('deck', 'A card rule takes priority over its list rule, then the board rule, then your personal default. An Off override disables your automatic archive rule for that scope. A more specific rule can enable it again.') }}</p>
		<NcLoadingIcon v-if="loading" />
		<p v-else-if="error" role="alert">
			{{ t('deck', 'Could not load the automatic archive overrides.') }}
		</p>
		<template v-else>
			<section v-for="group in groups"
				:key="group.scope"
				:aria-labelledby="'archive-rules-title-' + group.scope"
				:data-cy="'archive-rule-group-' + group.scope"
				class="archive-rule-group">
				<div class="archive-rule-group__header">
					<h3 :id="'archive-rules-title-' + group.scope">
						{{ group.title }}
					</h3>
					<NcButton v-if="group.scope !== 'user' || !hasUserRule"
						variant="secondary"
						:data-cy="'archive-add-' + group.scope"
						@click="chooseTarget(group.scope)">
						<template #icon>
							<PlusIcon :size="20" decorative />
						</template>
						{{ t('deck', 'Add rule') }}
					</NcButton>
				</div>
				<ul v-if="group.rules.length" class="archive-rule-group__rules">
					<li v-for="rule in group.rules"
						:key="rule.id"
						:class="{ 'archive-rule-row--selected': editor?.scope === group.scope && editor.id === rule.id }"
						class="archive-rule-row">
						<div class="archive-rule-row__details">
							<span dir="auto" class="archive-rule-row__title">{{ ruleTitle(rule) }}</span>
							<span>{{ ruleLabel(rule.rule) }}</span>
						</div>
						<NcButton variant="tertiary"
							:aria-label="t('deck', 'Edit archive rule for {target}', { target: ruleTitle(rule) })"
							data-cy="archive-edit-rule"
							@click="openEditor(group.scope, rule.id)">
							<template #icon>
								<PencilIcon :size="20" decorative />
							</template>
							{{ t('deck', 'Edit') }}
						</NcButton>
					</li>
				</ul>
				<p v-else-if="group.scope === 'user'">
					{{ t('deck', 'Off') }}
				</p>
				<p v-else>
					{{ t('deck', 'No overrides configured.') }}
				</p>

				<div v-if="editor?.scope === group.scope"
					ref="editorPane"
					tabindex="-1"
					class="archive-rule-group__editor">
					<h4>{{ editor.chooseTarget ? t('deck', 'Add rule') : t('deck', 'Edit rule') }}</h4>
					<ArchiveTargetPicker v-if="editor.chooseTarget && group.scope !== 'user'"
						:key="group.scope"
						:scope="group.scope"
						@select="editor.id = $event ?? null" />
					<ArchiveRuleEditor v-if="editor.id !== null"
						:key="group.scope + ':' + editor.id"
						:scope="group.scope"
						:entity-id="editor.id"
						@saved="finish"
						@cancel="closeEditor" />
					<NcButton v-else @click="closeEditor">
						{{ t('deck', 'Cancel') }}
					</NcButton>
				</div>
			</section>
		</template>
	</div>
</template>

<script setup>
import { computed, nextTick, onMounted, ref } from 'vue'
import { translate as t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import PlusIcon from 'vue-material-design-icons/Plus.vue'
import PencilIcon from 'vue-material-design-icons/PencilOutline.vue'
import { listArchiveRules } from '../../services/CompletedArchiveApi.js'
import ArchiveRuleEditor from './ArchiveRuleEditor.vue'
import ArchiveTargetPicker from './ArchiveTargetPicker.vue'
import { ruleLabel } from './archiveLabels.js'

const loading = ref(true)
const error = ref(false)
const editor = ref(null)
const editorPane = ref([])
const userRule = ref(null)
const hasUserRule = ref(false)
const overrides = ref([])
const groups = computed(() => [
	{
		scope: 'user',
		title: t('deck', 'All boards'),
		rules: hasUserRule.value ? [{ id: 0, title: t('deck', 'Personal default'), rule: userRule.value }] : [],
	},
	{ scope: 'board', title: t('deck', 'Board rules') },
	{ scope: 'stack', title: t('deck', 'List rules') },
	{ scope: 'card', title: t('deck', 'Card rules') },
].map(group => ({ ...group, rules: group.rules ?? overrides.value.filter(rule => rule.scope === group.scope) })))

/**
 * Format enough context to tell identically named lists and cards apart.
 *
 * @param {object} rule The configured rule and its target
 * @return {string} Target breadcrumb
 */
function ruleTitle(rule) {
	return [rule.boardTitle, rule.stackTitle, rule.title].filter(Boolean).join(' / ')
}

/**
 * Refresh the configured rules without changing the saved preferences.
 */
async function reload() {
	error.value = false
	try {
		const result = await listArchiveRules()
		userRule.value = result.user
		hasUserRule.value = result.hasUserRule
		overrides.value = result.overrides
	} catch {
		error.value = true
	} finally {
		loading.value = false
	}
}

/**
 * Open the editor for an existing rule.
 *
 * @param {string} scope Rule scope
 * @param {number} id Target identifier
 */
async function openEditor(scope, id) {
	editor.value = { scope, id, chooseTarget: false }
	await nextTick()
	editorPane.value[0]?.focus()
}

/**
 * Start a new rule at the requested scope.
 *
 * @param {string} scope Rule scope
 */
async function chooseTarget(scope) {
	editor.value = { scope, id: scope === 'user' ? 0 : null, chooseTarget: true }
	await nextTick()
	editorPane.value[0]?.focus()
}

/** Close the form after saving or cancelling. */
function closeEditor() {
	editor.value = null
}

/** Refresh the groups after a successful rule change. */
async function finish() {
	closeEditor()
	await reload()
}

onMounted(reload)
</script>

<style scoped>
.auto-archive-settings {
	display: grid;
	gap: 12px;
}

.archive-rule-group {
	display: grid;
	gap: 8px;
	padding: 12px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large);
}

.archive-rule-group__header,
.archive-rule-row {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: 8px;
}

.archive-rule-group h3,
.archive-rule-group h4 {
	margin: 0;
}

.archive-rule-row {
	flex-wrap: wrap;
	padding: 6px 8px;
	border-radius: var(--border-radius);
}

.archive-rule-row--selected {
	background: var(--color-background-hover);
}

.archive-rule-row__details,
.archive-rule-group__editor {
	display: grid;
	gap: 4px;
	min-inline-size: 0;
}

.archive-rule-row__title {
	font-weight: 600;
	overflow-wrap: anywhere;
}

.archive-rule-group__editor {
	gap: 12px;
	padding: 12px;
	background: var(--color-background-hover);
	border-radius: var(--border-radius);
}
</style>
