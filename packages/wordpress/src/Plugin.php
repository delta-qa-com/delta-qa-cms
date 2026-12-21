<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress;

use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Campaign;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Endpoint;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Model\Cms;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\OAuth\OAuthClient;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\SystemClock;

/**
 * Wires the plugin into WordPress.
 *
 * Delta-QA answers at its own service by default; an On-Premise installation names its address in
 * `wp-config.php`: `define( 'DELTA_QA_APP_URL', 'https://delta-qa.example.com' );`.
 */
final class Plugin
{
    public const VERSION = '0.1.0';

    public static function boot(string $pluginFile): void
    {
        add_action('init', static function () use ($pluginFile): void {
            load_plugin_textdomain('delta-qa', false, dirname(plugin_basename($pluginFile)) . '/languages');
        });
        $appUrl = self::appUrl();
        $linking = new Linking(Endpoint::forApp($appUrl), new WpHttpTransport(), new OptionConnectionStore());
        $campaign = Campaign::inAdmin(Cms::Wordpress, $appUrl);
        // An update is made in the admin, by WP-CLI or by WordPress itself from WP-Cron: watched in every request,
        // said only from WP-Cron.
        $delivery = new UpdateDelivery($linking, self::errorLog(...));
        $delivery->register();
        (new UpdateWatch($delivery))->register();
        // The state of the last verification is read by WP-Cron, shown by the admin.
        $judgement = new PendingJudgement($linking, $campaign, self::errorLog(...));
        $judgement->register();
        if (!is_admin()) {
            return;
        }
        $judgement->registerScreens();
        (new AdminPage($linking, $judgement, $appUrl, $campaign, $pluginFile, self::VERSION))->register();
    }

    /**
     * Writes a sentence in the error log of the site: what WP-Cron or a deletion cannot show. Never a token.
     */
    public static function errorLog(string $sentence): void
    {
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a deferred task can show nothing: the error log is where a failure is said.
        error_log($sentence);
    }

    /**
     * @return string the address of the screens of Delta-QA
     */
    public static function appUrl(): string
    {
        if (defined('DELTA_QA_APP_URL')) {
            $url = constant('DELTA_QA_APP_URL');
            if (!is_string($url) || $url === '') {
                throw new \InvalidArgumentException('DELTA_QA_APP_URL is defined but is not an address');
            }

            return $url;
        }

        return Endpoint::SAAS_URL;
    }

    /**
     * The deletion of the plugin: withdraws its access at Delta-QA, then forgets everything it keeps
     * ({@see Uninstallation}).
     */
    public static function uninstall(): void
    {
        (new Uninstallation(
            new OptionConnectionStore(),
            new OAuthClient(Endpoint::forApp(self::appUrl()), new WpHttpTransport(), new SystemClock()),
            self::errorLog(...),
        ))->run();
    }
}
