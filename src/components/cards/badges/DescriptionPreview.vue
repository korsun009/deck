<!--
  - SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<NcPopover :shown="shown"
		:triggers="[]"
		placement="top"
		popup-role="dialog"
		no-focus-trap
		no-close-on-click-outside
		@after-show="focusPreview">
		<template #trigger="{ attrs }">
			<button ref="trigger"
				type="button"
				class="description-trigger dragDisabled"
				v-bind="attrs"
				:aria-label="t('deck', 'Description')"
				:aria-pressed="pinned"
				@pointerenter="openOnHover"
				@pointerleave="scheduleClose"
				@pointerdown.stop
				@mousedown.stop
				@touchstart.stop
				@focus="openOnFocus"
				@blur="scheduleClose"
				@click.stop="togglePin">
				<slot />
			</button>
		</template>

		<div v-if="shown"
			ref="content"
			class="description-preview"
			dir="auto"
			role="dialog"
			tabindex="0"
			:aria-label="t('deck', 'Description')"
			@pointerenter="cancelClose"
			@pointerleave="scheduleClose"
			@focusin="cancelClose"
			@focusout="scheduleClose"
			@click.stop>
			<!-- Sanitized by DOMPurify before insertion. -->
			<!-- eslint-disable-next-line vue/no-v-html -->
			<div class="deck-description-preview__markdown" v-html="html" />
		</div>
	</NcPopover>
</template>

<script>
import MarkdownIt from 'markdown-it'
import MarkdownItLinkAttributes from 'markdown-it-link-attributes'
import MarkdownItTaskCheckbox from 'markdown-it-task-checkbox'

import { NcPopover } from '@nextcloud/vue'
import { translate as t } from '@nextcloud/l10n'
import DOMPurify from 'dompurify'
import { computed, onBeforeUnmount, ref, watch } from 'vue'

const markdown = new MarkdownIt({ html: false, linkify: true })
	.use(MarkdownItTaskCheckbox, { disabled: true, idPrefix: 'deck-description-preview-' })
	.use(MarkdownItLinkAttributes, { attrs: { target: '_blank', rel: 'noreferrer noopener' } })
</script>

<script setup>

const { description } = defineProps({
	description: {
		type: String,
		required: true,
	},
})

const shown = ref(false)
const pinned = ref(false)
const trigger = ref(null)
const content = ref(null)
const focusWhenMounted = ref(false)
let restoringFocus = false
let closeTimer

const html = computed(() => DOMPurify.sanitize(markdown.render(description), {
	ADD_ATTR: ['target'],
	// Keep hover previews from loading remote resources.
	FORBID_TAGS: ['img'],
}))

watch([content, focusWhenMounted], ([view, pending]) => {
	if (view && pending) requestAnimationFrame(focusPreview)
}, { flush: 'post' })

watch(shown, (open, _, onCleanup) => {
	if (!open) return
	window.addEventListener('pointerdown', onOutsidePointer, true)
	window.addEventListener('keydown', onEscape, true)
	onCleanup(() => {
		window.removeEventListener('pointerdown', onOutsidePointer, true)
		window.removeEventListener('keydown', onEscape, true)
	})
})

onBeforeUnmount(cancelClose)

/**
 * Clear a pending close when the pointer or focus enters the preview.
 */
function cancelClose() {
	clearTimeout(closeTimer)
}

/**
 * Display an ephemeral preview on pointer hover.
 *
 * @param {PointerEvent} event pointer event
 */
function openOnHover(event) {
	if (event.pointerType === 'touch') return
	cancelClose()
	shown.value = true
}

/**
 * Display a preview on keyboard focus. Restoring focus after Escape keeps the
 * preview closed until the user next interacts with the trigger.
 */
function openOnFocus() {
	if (restoringFocus) return
	cancelClose()
	shown.value = true
}

/**
 * Allow time to cross the popover's arrow without closing it.
 *
 * @param {PointerEvent|FocusEvent} event pointer or keyboard event
 */
function scheduleClose(event) {
	if (pinned.value) return
	const target = event.relatedTarget
	if (target instanceof Node && (trigger.value?.contains(target) || content.value?.contains(target))) return
	cancelClose()
	closeTimer = setTimeout(() => {
		if (!pinned.value) shown.value = false
	}, 180)
}

/**
 * Pin using the current pointer or transfer keyboard focus into the callout.
 *
 * @param {MouseEvent} event activation event
 */
function togglePin(event) {
	if (pinned.value) {
		dismiss()
		return
	}
	cancelClose()
	pinned.value = true
	shown.value = true
	focusWhenMounted.value = event.detail === 0
}

/**
 * Focus the scrollable preview once the teleported content is visible.
 */
function focusPreview() {
	if (!focusWhenMounted.value || !content.value) return
	content.value.focus({ preventScroll: true })
	if (document.activeElement === content.value) focusWhenMounted.value = false
}

/**
 * Leave the preview open for pointer input on its own trigger or content.
 *
 * @param {PointerEvent} event pointer event
 */
function onOutsidePointer(event) {
	const path = event.composedPath()
	if (!path.includes(trigger.value) && !path.includes(content.value)) dismiss()
}

/**
 * Close the preview and reset its pin.
 */
function dismiss() {
	cancelClose()
	pinned.value = false
	shown.value = false
	focusWhenMounted.value = false
}

/**
 * Close without activating the focused board or card keyboard shortcuts.
 *
 * @param {KeyboardEvent} event keyboard event
 */
function onEscape(event) {
	if (event.key !== 'Escape') return
	event.stopPropagation()
	event.preventDefault()
	const restore = content.value?.contains(document.activeElement)
	dismiss()
	if (restore) {
		restoringFocus = true
		trigger.value?.focus({ preventScroll: true })
		restoringFocus = false
	}
}
</script>

<style lang="scss" scoped>
.description-trigger {
	display: flex;
	align-items: center;
	gap: 2px;
	min-inline-size: 28px;
	min-block-size: var(--default-clickable-area);
	padding-inline: 2px;
	border: 0;
	background: transparent;
	color: inherit;
	cursor: pointer;

	&:hover,
	&:focus-visible,
	&[aria-pressed='true'] {
		background: var(--color-background-hover);
		color: var(--color-main-text);
	}
}

.description-preview {
	inline-size: min(320px, calc(100vw - 32px));
	max-block-size: min(280px, 45vh);
	overflow: auto;
	overscroll-behavior: contain;
	padding: 12px 14px;
	text-align: start;
	user-select: text;
	cursor: auto;
}

</style>

<style lang="scss">
@use '../../../css/markdown.scss' as markdown;

.deck-description-preview__markdown {
	@include markdown.render-markdown;

	a {
		opacity: 1;
	}

	> :last-child {
		margin-block-end: 0;
	}
}
</style>
