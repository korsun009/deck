<!--
  - SPDX-FileCopyrightText: 2020 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<div v-if="card" class="duedate" :data-due-state="schedule.target ? schedule.state : null">
		<transition name="zoom">
			<div v-if="schedule.target"
				class="due"
				:class="{ 'due--detailed': !compactMode }"
				:title="tooltip"
				:role="compactMode ? 'img' : null"
				:aria-label="compactMode ? tooltip : null">
				<component :is="icon"
					class="due--icon"
					:size="16"
					decorative />
				<div v-if="!compactMode" class="due--label">
					<template v-if="schedule.boundary === 'done'">
						{{ relativeDate }}
					</template>
					<template v-else>
						<div v-if="hasRange" class="due--range">
							<time :datetime="card.startdate">{{ startText }}</time>
							<span aria-hidden="true"> – </span>
							<time :datetime="card.duedate">{{ endText }}</time>
						</div>
						<div v-else>
							<span class="due--boundary">{{ boundaryLabel }}</span>
							{{ ' ' }}
							<time :datetime="card.duedate || card.startdate">{{ startText || endText }}</time>
						</div>
						<div class="due--details">
							<span v-if="duration">{{ duration }}</span>
							<span v-if="duration" aria-hidden="true">·</span>
							<span>{{ countdown }}</span>
						</div>
					</template>
				</div>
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
import { cardSchedule, formatCardDuration } from '../../../helpers/cardSchedule.js'
import { computed } from 'vue'

const useScheduleClock = createSharedComposable(() => useNow({ interval: 15_000 }))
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
	if (schedule.value.state === 'Overdue') return Clock
	if (hasRange.value) return CalendarRange
	return schedule.value.boundary === 'start' ? CalendarStart : ClockOutline
})

const locale = getCanonicalLocale()
const dateTimeFormat = new Intl.DateTimeFormat(locale, { dateStyle: 'medium', timeStyle: 'short' })
const timeFormat = new Intl.DateTimeFormat(locale, { timeStyle: 'short' })
const relativeDate = useFormatRelativeTime(computed(() => schedule.value.target ?? now.value))
const startText = computed(() => schedule.value.start ? dateTimeFormat.format(schedule.value.start) : '')
const endText = computed(() => {
	const { start, due } = schedule.value
	if (!due) return ''
	return (start?.toDateString() === due.toDateString() ? timeFormat : dateTimeFormat).format(due)
})
const duration = computed(() => {
	if (!hasRange.value) return ''
	const { start, due } = schedule.value
	const formatted = formatCardDuration(start, due, locale)
	return formatted ? t('deck', 'Duration {duration}', { duration: formatted }) : ''
})
const boundaryLabel = computed(() => schedule.value.boundary === 'start' ? t('deck', 'Start date') : t('deck', 'Due date'))
const countdown = computed(() => {
	if (!hasRange.value) return relativeDate.value
	return schedule.value.boundary === 'start'
		? t('deck', 'Starts {relative}', { relative: relativeDate.value })
		: t('deck', 'Due {relative}', { relative: relativeDate.value })
})
const tooltip = computed(() => {
	const { boundary, target } = schedule.value
	if (!target) return ''
	if (boundary === 'done') return dateTimeFormat.format(target)
	const dates = hasRange.value
		? [startText.value, endText.value].join(' – ')
		: [boundaryLabel.value, dateTimeFormat.format(target)].join(' ')
	return [dates, duration.value, countdown.value].filter(Boolean).join(' · ')
})
</script>

<style lang="scss" scoped>
	.duedate {
		min-inline-size: 0;
		max-inline-size: 100%;
	}

	.due {
		background-position: 4px center;
		border-radius: var(--border-radius-pill);
		padding: 1px 8px;
		font-size: 90%;
		display: flex;
		align-items: center;
		flex-shrink: 1;
		z-index: 2;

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

	.due--detailed {
		border-radius: var(--border-radius-element);
		align-items: flex-start;
		padding-block: 4px;
	}

	.due--icon {
		flex: none;
	}

	.due--label {
		min-inline-size: 0;
		margin-inline-start: 4px;
		font-size: 13px;
		line-height: 1.35;
	}

	.due--boundary {
		font-weight: 600;
	}

	.due--range time {
		white-space: nowrap;
	}

	.due--details {
		display: flex;
		flex-wrap: wrap;
		column-gap: 4px;
		font-size: 12px;
	}

	@media print {
		.due--details {
			display: none;
		}
	}
</style>
