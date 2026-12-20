<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

// The core as the plugin ships it: its namespace prefixed (`composer install` runs Strauss).
require_once dirname(__DIR__) . '/vendor-prefixed/autoload.php';
require_once dirname(__DIR__) . '/vendor/autoload.php';
require_once __DIR__ . '/Support/WP_Error.php';
require_once __DIR__ . '/Support/Automatic_Upgrader_Skin.php';
require_once __DIR__ . '/Support/WP_Admin_Bar.php';

if (!defined('ABSPATH')) {
    define('ABSPATH', '/var/www/html/');
}
if (!defined('WP_PLUGIN_DIR')) {
    define('WP_PLUGIN_DIR', '/var/www/html/wp-content/plugins');
}
