<!--
  - SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="period-clock">
		<div class="clock-heading">
			<button type="button"
				class="clock-button"
				:aria-label="t('deck', 'Back to calendar')"
				@click="$emit('back')">
				‹
			</button>
			<strong>{{ label }}</strong>
		</div>
		<div class="clock-units">
			<button type="button"
				class="clock-button"
				:aria-pressed="!selectMinutes"
				@click="selectMinutes = false">
				{{ t('deck', 'Hours') }} · {{ hour }}
			</button>
			<button type="button"
				class="clock-button"
				:aria-pressed="selectMinutes"
				@click="selectMinutes = true">
				{{ t('deck', 'Minutes') }} · {{ minute }}
			</button>
		</div>
		<div ref="values"
			class="clock-values"
			role="group"
			:aria-label="selectMinutes ? t('deck', 'Minutes') : t('deck', 'Hours')">
			<button v-for="value in values"
				:key="value"
				type="button"
				class="clock-button"
				:aria-pressed="value === (selectMinutes ? minute : hour)"
				@click="choose(value)">
				{{ value }}
			</button>
		</div>
		<div class="clock-units">
			<button type="button"
				class="clock-button clock-clear"
				:disabled="!time"
				@click="$emit('clear')">
				{{ t('deck', 'Clear time') }}
			</button>
			<button v-if="selectMinutes"
				type="button"
				class="clock-button"
				:disabled="minute === '00'"
				@click="adjust(-1)">
				{{ t('deck', '−1 min') }}
			</button>
			<button v-if="selectMinutes"
				type="button"
				class="clock-button"
				:disabled="minute === '59'"
				@click="adjust(1)">
				{{ t('deck', '+1 min') }}
			</button>
		</div>
	</div>
</template>

<script>
import { defineComponent } from 'vue'
import { normalizeTime } from '../../helpers/cardPeriod.js'

const pad = value => String(value).padStart(2, '0')

export default defineComponent({
	name: 'CardPeriodClock',
	props: {
		label: { type: String, required: true },
		time: { type: String, required: true },
	},
	emits: ['back', 'change', 'clear'],
	data: () => ({ selectMinutes: false }),
	computed: {
		normalizedTime() {
			return normalizeTime(this.time) ?? '00:00'
		},
		hour() {
			return this.normalizedTime.slice(0, 2)
		},
		minute() {
			return this.normalizedTime.slice(3)
		},
		values() {
			return this.selectMinutes
				? Array.from({ length: 12 }, (_, slot) => pad(slot * 5))
				: Array.from({ length: 24 }, (_, hour) => pad(hour))
		},
	},
	methods: {
		choose(value) {
			if (this.selectMinutes) {
				this.$emit('change', `${this.hour}:${value}`)
			} else {
				this.$emit('change', `${value}:${this.minute}`)
				this.selectMinutes = true
				this.$nextTick(() => {
					const options = this.$refs.values
					const selected = options?.querySelector('[aria-pressed="true"]') ?? options?.querySelector('button')
					selected?.focus()
				})
			}
		},
		adjust(offset) {
			this.$emit('change', `${this.hour}:${pad(Number(this.minute) + offset)}`)
		},
	},
})
</script>

<style scoped lang="scss">
.period-clock {
	display: grid;
	align-content: start;
	gap: 4px;
}

.clock-heading,
.clock-units {
	display: flex;
	align-items: center;
	gap: 4px;
}

.clock-values {
	display: grid;
	grid-template-columns: repeat(6, minmax(0, 1fr));
	gap: 4px;
}

.clock-clear {
	margin-inline-end: auto;
}

.clock-button {
	min-inline-size: 0;
	min-block-size: 30px;
	margin: 0;
	padding: 0 6px;
	border: 0;
	border-radius: var(--border-radius-element);
	background: var(--color-background-hover);
	color: var(--color-main-text);
	font-variant-numeric: tabular-nums;

	&:hover:not(:disabled) {
		background: var(--color-background-dark);
	}

	&[aria-pressed='true'] {
		background: var(--color-primary-element);
		color: var(--color-primary-element-text);
	}
}
</style>
