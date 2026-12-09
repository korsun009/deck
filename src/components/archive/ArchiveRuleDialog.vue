<!--
  - SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<NcDialog v-if="target"
		:name="t('deck', 'Automatic archive rule')"
		@update:open="target = null">
		<ArchiveRuleEditor :key="target.scope + ':' + target.entityId" v-bind="target" />
	</NcDialog>
</template>

<script setup>
import { onMounted, onUnmounted, ref } from 'vue'
import { subscribe, unsubscribe } from '@nextcloud/event-bus'
import { translate as t } from '@nextcloud/l10n'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import ArchiveRuleEditor from './ArchiveRuleEditor.vue'

const target = ref(null)

/**
 *
 * @param value
 */
function edit(value) {
	target.value = value
}

onMounted(() => subscribe('deck:auto-archive:edit', edit))
onUnmounted(() => unsubscribe('deck:auto-archive:edit', edit))
</script>
