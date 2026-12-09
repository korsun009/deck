/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { translate as t, translatePlural as n } from '@nextcloud/l10n'

/**
 *
 * @param scope
 */
export function scopeLabel(scope) {
	return {
		default: t('deck', 'Deck default'),
		user: t('deck', 'Personal default'),
		board: t('deck', 'Board'),
		stack: t('deck', 'List'),
		card: t('deck', 'Card'),
	}[scope]
}

/**
 *
 * @param rule
 */
export function ruleLabel(rule) {
	if (rule.mode === 'off') return t('deck', 'Off')
	if (rule.delayHours % 24 === 0) {
		return n('deck', '%n day after completion', '%n days after completion', rule.delayHours / 24)
	}
	return n('deck', '%n hour after completion', '%n hours after completion', rule.delayHours)
}
