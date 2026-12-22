<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress;

use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Campaign;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Endpoint;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Extension;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Model\Cms;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\SystemClock;

/**
 * Wires the plugin into WordPress.
 *
 * Delta-QA answers at its own service by default; an On-Premise installation names its address in
 * `wp-config.php`: `define( 'DELTA_QA_APP_URL', 'https://delta-qa.example.com' );`.
 */
final class Plugin
{
    public const VERSION = '0.1.1';

    public static function boot(string $pluginFile): void
    {
        add_action('init', static function () use ($pluginFile): void {
            load_plugin_textdomain('delta-qa', false, dirname(plugin_basename($pluginFile)) . '/languages');
        });
        add_filter('load_textdomain_mofile', [RegionalLanguages::class, 'nearest'], 10, 2);
        register_deactivation_hook($pluginFile, [DeferredTask::class, 'clear']);
        $appUrl = self::appUrl();
        $endpoint = self::endpoint($appUrl);
        if ($endpoint === null) {
            add_action('admin_notices', [self::class, 'sayTheAddressIsNone']);

            return;
        }
        $extension = self::extension($endpoint);
        $campaign = Campaign::inAdmin(Cms::Wordpress, $appUrl);
        // An update is made in the admin, by WP-CLI, or by WordPress itself from WP-Cron: any request may make one.
        (new AutomaticUpdates())->register();
        (new UpdateWatch($extension, plugin_basename($pluginFile)))->register();
        $judgement = new PendingJudgement($extension, $campaign);
        $judgement->register();
        if (is_admin()) {
            $judgement->registerScreens();
            (new NotCheckedNotice($extension))->register();
            (new AdminPage($extension, new ConnectionWindow($extension), $judgement, $campaign, $appUrl))->register();
            (new PageScript($extension, $campaign, $appUrl, $pluginFile, self::VERSION))->register();
        }
    }

    /**
     * The deletion of the plugin.
     */
    public static function uninstall(): void
    {
        $endpoint = self::endpoint(self::appUrl());
        (new Uninstallation($endpoint === null ? null : self::extension($endpoint)()))->run();
    }

    /**
     * The address of Delta-QA is written by hand: a mistake there stops the plugin, never the site.
     */
    public static function sayTheAddressIsNone(): void
    {
        if (current_user_can(AdminPage::CAPABILITY)) {
            wp_admin_notice(
                esc_html__('Delta-QA does not check this site: the address of Delta-QA written in wp-config.php (DELTA_QA_APP_URL) is not a web address. Correct it, for example: https://delta-qa.example.com', 'delta-qa'),
                ['type' => 'error'],
            );
        }
    }

    /**
     * @return string the address of the screens of Delta-QA
     */
    private static function appUrl(): string
    {
        $url = defined('DELTA_QA_APP_URL') ? constant('DELTA_QA_APP_URL') : Endpoint::SAAS_URL;

        return is_string($url) ? $url : '';
    }

    /**
     * @return Endpoint|null null when the address is not a web address
     */
    private static function endpoint(string $appUrl): ?Endpoint
    {
        try {
            return Endpoint::forApp($appUrl);
        } catch (\InvalidArgumentException) {
            return null;
        }
    }

    /**
     * @return \Closure(): Extension the extension, put together the first time it is needed: most requests only show a
     *                               page to a visitor
     */
    private static function extension(Endpoint $endpoint): \Closure
    {
        $extension = null;

        return static function () use (&$extension, $endpoint): Extension {
            return $extension ??= new Extension(
                $endpoint,
                new WpHttpTransport(),
                new OptionConnectionStore(),
                new OptionMemory(),
                new WordPressSite(),
                new InstalledSoftware(new AutomaticUpdates()),
                new SystemClock(),
                ErrorLog::failure(...),
            );
        };
    }
}
