<!--
  - SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<NcPopover :shown="shown"
		:placement="placement"
		no-close-on-click-outside
		popup-role="dialog"
		:aria-label="t('deck', 'Card dates')"
		@update:shown="setShown">
		<template #trigger>
			<NcButton ref="trigger"
				variant="secondary"
				:disabled="saving"
				data-cy-card-period>
				<template #icon>
					<CalendarRangeOutline :size="20" decorative />
				</template>
				{{ triggerLabel }}
			</NcButton>
		</template>

		<div v-if="draft"
			ref="panel"
			class="period-picker"
			:style="{ maxBlockSize: maxHeight ? `${maxHeight}px` : null }"
			@keydown.esc.stop.prevent="escape">
			<div class="period-view" @click.self="closeClock">
				<CardPeriodClock v-if="clock"
					:key="clock"
					:label="clockLabel(clock)"
					:time="draft[clock].time"
					@back="closeClock"
					@clear="clearTime"
					@change="typeTime(clock, $event)" />
				<div class="period-calendar" :inert="!!clock">
					<div class="month-nav">
						<button type="button"
							class="period-icon"
							:aria-label="t('deck', 'Previous month')"
							@click="navigateMonth(-1)">
							<ChevronLeft :size="20" decorative />
						</button>
						<strong aria-live="polite">{{ monthTitle }}</strong>
						<button type="button"
							class="period-icon"
							:aria-label="t('deck', 'Next month')"
							@click="navigateMonth(1)">
							<ChevronRight :size="20" decorative />
						</button>
					</div>
					<div ref="calendar"
						class="calendar-days"
						@keydown="moveDay"
						@pointerleave="hoverDay = null">
						<span v-for="(weekday, index) in weekdays"
							:key="index"
							class="weekday"
							aria-hidden="true">{{ weekday }}</span>
						<button v-for="day in days"
							:key="day"
							type="button"
							class="calendar-day"
							:class="{
								'calendar-day--other': !day.startsWith(month),
								'calendar-day--range': inRange(day, draft),
								'calendar-day--preview': inRange(day, preview),
								'calendar-day--preview-edge': day === preview?.start?.date || day === preview?.end?.date,
							}"
							:tabindex="focusedDay === day ? 0 : -1"
							:data-day="day"
							:aria-label="dateLabel(day)"
							:aria-current="day === today ? 'date' : undefined"
							:aria-pressed="day === draft.start?.date || day === draft.end?.date"
							@pointerenter="hoverDay = day"
							@click="chooseDay(day)">
							{{ Number(day.slice(-2)) }}
						</button>
					</div>
				</div>
			</div>

			<div ref="boundaries" class="period-boundaries" @click="handleBoundaryClick">
				<div v-for="boundary in ['start', 'end']" :key="boundary" class="period-boundary">
					<button type="button"
						class="boundary-date"
						:aria-pressed="activeBoundary === boundary"
						@click="editBoundary(boundary)">
						<span>{{ boundary === 'start' ? t('deck', 'Start date') : t('deck', 'Due date') }}</span>
						<span class="boundary-date-value">{{ draft[boundary] ? dateLabel(draft[boundary].date, true) : '—' }}</span>
					</button>
					<input type="text"
						class="period-time"
						dir="ltr"
						inputmode="numeric"
						maxlength="5"
						autocomplete="off"
						:placeholder="t('deck', 'hh:mm')"
						:aria-label="clockLabel(boundary)"
						:disabled="!draft[boundary]"
						:value="draft[boundary]?.time ?? ''"
						@focus="$event.target.select()"
						@pointerdown="timePointerX = $event.clientX"
						@click="selectTimePart"
						@input="typeTime(boundary, $event.target.value)"
						@blur="formatTime(boundary)"
						@keydown.enter.prevent="finish">
					<button type="button"
						class="period-icon"
						:data-clock="boundary"
						:aria-label="boundary === 'start' ? t('deck', 'Pick start time') : t('deck', 'Pick due time')"
						:aria-pressed="clock === boundary"
						:disabled="!draft[boundary]"
						@click="openClock(boundary)">
						<ClockOutline :size="18" decorative />
					</button>
					<button type="button"
						class="period-icon"
						:class="{ 'period-icon--hidden': !draft[boundary] }"
						:aria-label="boundary === 'start' ? t('deck', 'Remove start date') : t('deck', 'Remove due date')"
						:disabled="!draft[boundary]"
						@click="clearBoundary(boundary)">
						<Close :size="16" decorative />
					</button>
				</div>
			</div>

			<div class="period-footer">
				<p class="period-status" role="status" :title="error">
					{{ error }}
				</p>
				<NcButton variant="primary" :disabled="saving" @click="finish">
					{{ t('deck', 'Apply dates') }}
				</NcButton>
			</div>
		</div>
	</NcPopover>
</template>

<script>
import { defineComponent } from 'vue'
import { onClickOutside } from '@vueuse/core'
import { getCanonicalLocale, getFirstDay } from '@nextcloud/l10n'
import { NcButton, NcPopover } from '@nextcloud/vue'
import CalendarRangeOutline from 'vue-material-design-icons/CalendarRangeOutline.vue'
import ChevronLeft from 'vue-material-design-icons/ChevronLeft.vue'
import ChevronRight from 'vue-material-design-icons/ChevronRight.vue'
import ClockOutline from 'vue-material-design-icons/ClockOutline.vue'
import Close from 'vue-material-design-icons/Close.vue'
import { calendarDays, createPeriod, normalizeTime, periodPopoverPlacement, periodUpdate, selectDay, shiftDay } from '../../helpers/cardPeriod.js'
import CardPeriodClock from './CardPeriodClock.vue'

export default defineComponent({
	name: 'CardPeriodPicker',
	components: { CalendarRangeOutline, CardPeriodClock, ChevronLeft, ChevronRight, ClockOutline, Close, NcButton, NcPopover },
	props: {
		card: { type: Object, required: true },
		saveDates: { type: Function, required: true },
	},
	data() {
		return {
			locale: getCanonicalLocale(),
			firstWeekday: getFirstDay(),
			shown: false,
			placement: 'bottom-start',
			maxHeight: null,
			saving: false,
			clock: null,
			draft: null,
			initialDates: null,
			activeBoundary: null,
			focusedDay: null,
			hoverDay: null,
			timePointerX: null,
			month: null,
			today: null,
			error: '',
		}
	},
	computed: {
		triggerLabel() {
			const { start, end } = createPeriod(this.card)
			const label = value => [this.dateLabel(value.date, true), value.time].filter(Boolean).join(' ')
			if (start && end) return t('deck', '{start} – {end}', { start: label(start), end: label(end) })
			if (start) return t('deck', 'Starts {date}', { date: label(start) })
			if (end) return t('deck', 'Due {date}', { date: label(end) })
			return t('deck', 'Choose dates')
		},
		monthTitle() {
			return this.formatDate(`${this.month}-01`, { month: 'long', year: 'numeric' })
		},
		weekdays() {
			const first = shiftDay('2026-01-04', this.firstWeekday)
			return Array.from({ length: 7 }, (_, index) => this.formatDate(shiftDay(first, index), { weekday: 'short' }))
		},
		days() {
			return calendarDays(this.month, this.firstWeekday)
		},
		preview() {
			const { start, end } = this.draft
			if (!this.hoverDay || (!this.activeBoundary && Boolean(start) === Boolean(end))) return null
			return selectDay(this.draft, this.hoverDay, this.activeBoundary)
		},
	},
	mounted() {
		this.stopOutsideClick = onClickOutside(() => this.$refs.panel, () => {
			if (!this.shown || this.saving) return
			if (this.clock) this.closeClock(false)
			else this.shown = false
		}, { ignore: [() => this.$el] })
		window.addEventListener('resize', this.fitPopover)
	},
	beforeUnmount() {
		this.stopOutsideClick()
		window.removeEventListener('resize', this.fitPopover)
	},
	methods: {
		formatDate(day, options) {
			return new Intl.DateTimeFormat(this.locale, { ...options, timeZone: 'UTC' }).format(new Date(day))
		},
		dateLabel(day, short = false) {
			return this.formatDate(day, short
				? { month: 'short', day: 'numeric' }
				: { dateStyle: 'full' })
		},
		clockLabel(boundary) {
			return boundary === 'start' ? t('deck', 'Start time') : t('deck', 'Due time')
		},
		setShown(value) {
			if (value) {
				this.fitPopover()
				this.today = createPeriod({ startdate: new Date() }).start.date
				const { startdate, duedate } = this.card
				this.initialDates = { startdate, duedate }
				this.draft = createPeriod(this.initialDates)
				this.activeBoundary = null
				this.hoverDay = null
				this.clock = null
				this.error = ''
				this.focusedDay = this.draft.start?.date ?? this.draft.end?.date ?? this.today
				this.month = this.focusedDay.slice(0, 7)
			} else {
				this.clock = null
			}
			this.shown = value
		},
		fitPopover() {
			const trigger = this.$refs.trigger?.$el
			if (!trigger) return
			const rtl = getComputedStyle(trigger).direction === 'rtl'
			const { placement, maxHeight } = periodPopoverPlacement(trigger.getBoundingClientRect(), window.innerWidth, window.innerHeight, rtl)
			this.placement = placement
			this.maxHeight = maxHeight
		},
		navigateMonth(offset) {
			this.hoverDay = null
			const day = new Date(`${this.month}-01T00:00:00Z`)
			day.setUTCMonth(day.getUTCMonth() + offset)
			this.focusedDay = day.toISOString().slice(0, 10)
			this.month = this.focusedDay.slice(0, 7)
		},
		moveDay(event) {
			const offsets = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 }
			const offset = offsets[event.key]
			const day = event.target.dataset.day
			if (!day || !offset) return

			event.preventDefault()
			this.focusedDay = shiftDay(day, offset)
			this.hoverDay = this.focusedDay
			if (!this.days.includes(this.focusedDay)) this.month = this.focusedDay.slice(0, 7)
			this.focusCalendarDay()
		},
		focusCalendarDay() {
			this.$nextTick(() => this.$refs.calendar?.querySelector(`[data-day="${this.focusedDay}"]`)?.focus())
		},
		chooseDay(day) {
			this.draft = selectDay(this.draft, day, this.activeBoundary)
			this.activeBoundary = null
			this.hoverDay = null
			this.focusedDay = day
			this.error = ''
		},
		inRange(day, period) {
			const start = period?.start?.date
			const end = period?.end?.date
			return !!start && !!end && ((start < day && day < end) || (end < day && day < start))
		},
		editBoundary(boundary) {
			this.clock = null
			this.activeBoundary = boundary
			this.hoverDay = null
			this.focusedDay = this.draft[boundary]?.date ?? this.focusedDay
			this.month = this.focusedDay.slice(0, 7)
			this.focusCalendarDay()
		},
		clearBoundary(boundary) {
			if (this.clock === boundary) this.clock = null
			this.draft[boundary] = null
			this.error = ''
		},
		openClock(boundary) {
			if (this.clock === boundary) {
				this.closeClock()
				return
			}
			this.clock = boundary
			this.hoverDay = null
			this.error = ''
		},
		handleBoundaryClick(event) {
			if (this.clock && !event.target.closest('[data-clock]')) this.closeClock(false)
		},
		closeClock(restoreFocus = true) {
			const boundary = this.clock
			this.clock = null
			if (restoreFocus && boundary) {
				this.$refs.boundaries?.querySelector(`[data-clock="${boundary}"]`)?.focus()
			}
		},
		clearTime() {
			this.typeTime(this.clock, '')
			this.closeClock()
		},
		selectTimePart(event) {
			const input = event.currentTarget
			if (event.detail !== 1 || event.shiftKey || Math.abs(event.clientX - this.timePointerX) > 4) return
			const colon = input.value.indexOf(':')
			if (colon < 0) {
				input.select()
				return
			}
			const bounds = input.getBoundingClientRect()
			const offset = event.clientX - (bounds.left + bounds.width / 2)
			if (Math.abs(offset) <= 4) input.select()
			else if (offset < 0) input.setSelectionRange(0, colon)
			else input.setSelectionRange(colon + 1, input.value.length)
		},
		typeTime(boundary, value) {
			this.draft[boundary].time = value
			this.error = ''
		},
		formatTime(boundary) {
			const value = this.draft[boundary]
			if (value) value.time = normalizeTime(value.time) ?? value.time.trim()
		},
		escape() {
			if (this.clock) this.closeClock()
			else if (!this.saving) this.shown = false
		},
		async finish() {
			if (this.saving) return

			let dates
			try {
				dates = periodUpdate(this.draft, this.initialDates)
			} catch (error) {
				this.error = error.message === 'range'
					? t('deck', 'Due date is before the start date')
					: t('deck', 'Enter a valid time')
				return
			}
			if (dates) {
				this.saving = true
				this.error = ''
				try {
					await this.saveDates(dates)
				} catch {
					this.error = t('deck', 'Could not save dates')
					return
				} finally {
					this.saving = false
				}
			}
			this.clock = null
			this.shown = false
		},
	},
})
</script>

<style scoped lang="scss">
.period-picker {
	box-sizing: border-box;
	inline-size: min(330px, calc(100vw - 32px));
	max-block-size: calc(100dvh - 24px);
	overflow-y: auto;
	padding: 8px;
}

.period-view {
	display: grid;
	grid-template-areas: 'picker';
	align-items: start;

	> * {
		grid-area: picker;
	}
}

.period-calendar[inert] {
	visibility: hidden;
	pointer-events: none;
}

.month-nav,
.calendar-days,
.period-boundary {
	display: grid;
	align-items: center;
}

.month-nav {
	grid-template-columns: 32px minmax(0, 1fr) 32px;
	text-align: center;
	text-transform: capitalize;
}

.calendar-days {
	grid-template-columns: repeat(7, minmax(0, 1fr));
	grid-auto-rows: 32px;
	text-align: center;
}

.weekday {
	line-height: 22px;
	color: var(--color-text-maxcontrast);
}

.calendar-day,
.period-icon,
.boundary-date {
	box-sizing: border-box;
	min-inline-size: 0;
	min-block-size: 32px;
	margin: 0;
	padding: 0;
	border: 0;
	border-radius: var(--border-radius-element);
	background: transparent;
	color: var(--color-main-text);

	&:hover:not(:disabled),
	&[aria-pressed='true'] {
		background: var(--color-background-hover);
	}

	&:focus-visible {
		outline: 2px solid var(--color-primary-element);
		outline-offset: -2px;
	}
}

.calendar-day {
	block-size: 32px;
	min-height: 0;
	font-variant-numeric: tabular-nums;

	&--other {
		color: var(--color-text-maxcontrast);
	}

	&--range,
	&--preview {
		border-radius: 0;
		background: var(--color-primary-element-light);
		color: var(--color-main-text);
	}

	&--preview-edge {
		box-shadow: inset 0 0 0 1px var(--color-primary-element);
	}

	&[aria-current='date'] {
		box-shadow: inset 0 0 0 1px var(--color-primary-element);
	}

	&[aria-pressed='true'] {
		background: var(--color-primary-element);
		color: var(--color-primary-element-text);
	}
}

.period-boundaries {
	display: grid;
	gap: 4px;
	padding-block-start: 6px;
	border-block-start: 1px solid var(--color-border);
}

.period-boundary {
	grid-template-columns: minmax(0, 1fr) 62px 30px 26px;
	gap: 4px;
}

.boundary-date {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: 4px;
	padding-inline: 5px;
	text-align: start;
	white-space: nowrap;

	span {
		overflow: hidden;
		text-overflow: ellipsis;
	}
}

.boundary-date-value {
	color: var(--color-text-maxcontrast);
}

.period-time {
	inline-size: 100%;
	min-inline-size: 0;
	min-block-size: 32px;
	margin: 0;
	padding: 0 2px;
	border: 1px solid var(--color-border-maxcontrast);
	border-radius: var(--border-radius-element);
	background: var(--color-main-background);
	color: var(--color-main-text);
	text-align: center;
	font-family: monospace;
	font-variant-numeric: tabular-nums;

	&::selection {
		background: var(--color-primary-element);
		color: var(--color-primary-element-text);
	}
}

.period-icon {
	display: inline-flex;
	align-items: center;
	justify-content: center;

	&--hidden {
		visibility: hidden;
	}
}

.period-footer {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: 6px;
	margin-block-start: 4px;
}

/* The arrow represents the reading direction in right-to-left languages. */
:dir(rtl) .month-nav .period-icon {
	transform: scaleX(-1);
}

.period-status {
	flex: 1;
	overflow: hidden;
	color: var(--color-error-text);
	text-overflow: ellipsis;
	white-space: nowrap;
}
</style>
