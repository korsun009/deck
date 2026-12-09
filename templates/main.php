<?php

/**
 * SPDX-FileCopyrightText: 2018 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

if ($_['cardEmbed'] ?? false) {
	style('deck', 'card-embed-shell');
}
script('deck', 'deck-main');
