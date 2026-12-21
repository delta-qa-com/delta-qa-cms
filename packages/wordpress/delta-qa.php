<?php
/**
 * Plugin Name:       Delta-QA Safe Updates
 * Plugin URI:        https://delta-qa.com?utm_source=wordpress.org&utm_medium=store&utm_campaign=wordpress&utm_content=plugin-uri
 * Description:       After each update of WordPress, of a plugin or of the theme, Delta-QA verifies the pages of your site and shows you what changed.
 * Version:           0.1.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Author:            Delta-QA
 * Author URI:        https://delta-qa.com?utm_source=wordpress.org&utm_medium=store&utm_campaign=wordpress&utm_content=author-uri
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       delta-qa
 * Domain Path:       /languages
 *
 * @package DeltaQa\WordPress
 */

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/autoload.php';

\DeltaQa\WordPress\Plugin::boot(__FILE__);
