<?php
/**
 * When the plugin is deleted: withdraws its access at Delta-QA, then deletes what it keeps.
 *
 * @package DeltaQa\WordPress
 */

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

require_once __DIR__ . '/autoload.php';

\DeltaQa\WordPress\Plugin::uninstall();
