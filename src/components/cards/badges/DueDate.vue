<!--
  - SPDX-FileCopyrightText: 2020 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<div v-if="card"
		class="duedate"
		:data-due-state="schedule.target ? schedule.state : null"
		:data-start-future="schedule.boundary === 'start' && schedule.target > now || undefined">
		<transition name="zoom">
			<div v-if="schedule.target"
				class="due"
				:title="tooltip"
				:role="compactMode ? 'img' : null"
				:aria-label="compactMode ? tooltip : null">
				<component :is="icon"
					class="due--icon"
					:size="16"
					decorative />
				<span v-if="!compactMode" class="due--label">
					{{ label }}
				</span>
			</div>
		</transition>
	</div>
</template>

<script>
import { createSharedComposable, useNow } from '@vueuse/core'

import Clock from 'vue-material-design-icons/Clock.vue'
import ClockOutline from 'vue-material-design-icons/ClockOutline.vue'
import CalendarRange from 'vue-material-design-icons/CalendarRangeOutline.vue'
import CalendarStart from 'vue-material-design-icons/CalendarStartOutline.vue'
import CheckCircle from 'vue-material-design-icons/CheckCircle.vue'
import { useFormatRelativeTime } from '@nextcloud/vue'
import { getCanonicalLocale, translate as t } from '@nextcloud/l10n'
import { useSettingsStore } from '../../../stores/settings.js'
import { cardSchedule, formatCardDuration, nearCardCountdown } from '../../../helpers/cardSchedule.js'
import { createPeriod } from '../../../helpers/cardPeriod.js'
import { computed } from 'vue'

const useScheduleClock = createSharedComposable(() => useNow({ interval: 5_000 }))
</script>

<script setup>

const { card } = defineProps({
	card: {
		type: Object,
		default: null,
	},
})

const settingsStore = useSettingsStore()
const compactMode = computed(() => settingsStore.compactMode)
const now = useScheduleClock()
const schedule = computed(() => cardSchedule(card, now.value))
const hasRange = computed(() => schedule.value.start !== null && schedule.value.due !== null)
const icon = computed(() => {
	if (schedule.value.state === 'Done') return CheckCircle
	if (hasRange.value) return CalendarRange
	if (schedule.value.state === 'Overdue') return Clock
	return schedule.value.boundary === 'start' ? CalendarStart : ClockOutline
})

const locale = getCanonicalLocale()
const dateTimeFormat = new Intl.DateTimeFormat(locale, { dateStyle: 'medium', timeStyle: 'short' })
const dateFormat = new Intl.DateTimeFormat(locale, { dateStyle: 'medium' })
const timeFormat = new Intl.DateTimeFormat(locale, { timeStyle: 'short' })
const secondsFormat = new Intl.RelativeTimeFormat(locale, { numeric: 'auto', style: 'short' })
const period = computed(() => createPeriod(card ?? {}))
const relativeDate = useFormatRelativeTime(computed(() => schedule.value.target ?? now.value))
const relativeSchedule = computed(() => {
	const { target, boundary } = schedule.value
	if (!target || boundary === 'done') return relativeDate.value
	const remaining = target - now.value
	const duration = nearCardCountdown(target, now.value, locale)
	if (duration) {
		return remaining > 0
			? t('deck', 'in {duration}', { duration })
			: t('deck', '{duration} ago', { duration })
	}
	if (Math.abs(remaining) < 60_000) {
		return secondsFormat.format(Math.trunc(remaining / 1000), 'second')
	}
	return relativeDate.value
})
const startText = computed(() => {
	return schedule.value.start
		? (period.value.start?.time ? dateTimeFormat : dateFormat).format(schedule.value.start)
		: ''
})
const endText = computed(() => {
	const { start, due } = schedule.value
	if (!due) return ''
	if (!period.value.end?.time) return dateFormat.format(due)
	return (start?.toDateString() === due.toDateString() ? timeFormat : dateTimeFormat).format(due)
})
const duration = computed(() => {
	if (!period.value.start?.time || !period.value.end?.time) return ''
	const { start, due } = schedule.value
	const formatted = formatCardDuration(start, due, locale)
	return formatted ? t('deck', 'Duration {duration}', { duration: formatted }) : ''
})
const boundaryLabel = computed(() => schedule.value.boundary === 'start' ? t('deck', 'Start date') : t('deck', 'Due date'))
const countdown = computed(() => {
	if (schedule.value.boundary === 'done') return relativeSchedule.value
	return schedule.value.boundary === 'start'
		? t('deck', 'Starts {relative}', { relative: relativeSchedule.value })
		: t('deck', 'Due {relative}', { relative: relativeSchedule.value })
})
const label = computed(() => {
	if (hasRange.value || schedule.value.boundary === 'start') return countdown.value
	return relativeSchedule.value
})
const tooltip = computed(() => {
	const { boundary, target } = schedule.value
	if (!target) return ''
	if (boundary === 'done') return dateTimeFormat.format(target)
	const dates = hasRange.value
		? [startText.value, endText.value].join(' – ')
		: [boundaryLabel.value, boundary === 'start' ? startText.value : endText.value].join(' ')
	return [dates, duration.value, countdown.value].filter(Boolean).join(' · ')
})
</script>

<style lang="scss" scoped>
	.duedate {
		min-inline-size: 0;
		max-inline-size: 100%;
		flex-shrink: 1;
	}

	.due {
		background-position: 4px center;
		border-radius: var(--border-radius-pill);
		padding: 1px 8px;
		font-size: 90%;
		display: flex;
		align-items: center;
		min-inline-size: 0;
		z-index: 2;

		[data-start-future='true'] & {
			box-shadow: inset 0 0 0 1px var(--color-border-maxcontrast);
		}
		[data-due-state='StartSoon'] & {
			color: var(--color-warning-text);
			box-shadow: inset 0 0 0 1px var(--color-warning-text);
		}
		[data-due-state='Overdue'] & {
			color: var(--color-element-error, var(--color-error-text));
			background-color: rgba(var(--color-error-rgb), .5);
		}
		[data-due-state='Now'] & {
			color: var(--color-element-warning, var(--color-warning-text));
			background-color: rgba(var(--color-warning-rgb), .5);
		}
		[data-due-state='Done'] & {
			color: var(--color-element-success, var(--color-success-text));
			background-color: rgba(var(--color-success-rgb), .5);
		}
	}

	.due--icon {
		flex: none;
	}

	.due--label {
		min-inline-size: 0;
		margin-inline-start: 4px;
		font-size: 13px;
		line-height: 1.35;
		white-space: nowrap;
		overflow: hidden;
		text-overflow: ellipsis;
	}
</style>
