<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

// The core as the plugin ships it: its namespace prefixed (`composer install` runs Strauss).
require_once dirname(__DIR__) . '/vendor-prefixed/autoload.php';
require_once dirname(__DIR__) . '/vendor/autoload.php';
require_once __DIR__ . '/Support/WP_Error.php';
require_once __DIR__ . '/Support/WP_Admin_Bar.php';
require_once __DIR__ . '/Support/clock.php';

// The folder of WordPress: the plugin reads in its files what an update has just changed.
if (!defined('ABSPATH')) {
    define('ABSPATH', sys_get_temp_dir() . '/delta-qa-wordpress-' . getmypid() . '/');
    register_shutdown_function(static fn () => \DeltaQa\WordPress\Tests\Support\WordPressTestCase::removeFiles(rtrim(ABSPATH, '/')));
}
