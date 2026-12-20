<?php
/**
 * Loads the classes of the plugin, and the core it ships under its own namespace: for the plugin and for its
 * deletion alike.
 *
 * @package DeltaQa\WordPress
 */

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

// The core, its namespace prefixed so that another plugin shipping another version of it never collides.
require_once __DIR__ . '/vendor-prefixed/autoload.php';

spl_autoload_register(static function (string $name): void {
    $prefix = 'DeltaQa\\WordPress\\';
    if (strncmp($name, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $file = __DIR__ . '/src/' . str_replace('\\', '/', substr($name, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});
