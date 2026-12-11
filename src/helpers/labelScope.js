/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * @param {{ stackId?: number|null }} label A board or list tag
 * @param {number|null} stackId The current list
 * @return {boolean} Whether the tag can be applied in this list
 */
export function labelAppliesToStack(label, stackId) {
	return label.stackId == null || label.stackId === stackId
}
