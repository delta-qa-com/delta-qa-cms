<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress;

use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Model\UpdateKind;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Updates\Software;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Updates\SoftwareInventoryInterface;

/**
 * WordPress, its plugins, the theme of the site and the parent of this one, by what their files say now: an update made
 * in this very process left the versions of before in the memory of WordPress.
 */
final class InstalledSoftware implements SoftwareInventoryInterface
{
    public function __construct(private readonly AutomaticUpdates $automatic)
    {
    }

    public function installed(): array
    {
        return [
            $this->software(UpdateKind::Core, 'core', 'wordpress', ['Name' => 'WordPress', 'Version' => self::wordpressVersion()], true),
            ...$this->plugins(),
            ...$this->themes(),
        ];
    }

    public static function wordpressVersion(): string
    {
        // As WordPress reads its own version when it must not trust the one in memory.
        require ABSPATH . 'wp-includes/version.php';
        /** @var string $wp_version */

        return $wp_version;
    }

    /**
     * @return list<Software> the ones that do not run included
     */
    private function plugins(): array
    {
        if (!function_exists('get_plugins')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        wp_cache_delete('plugins', 'plugins');
        $installed = get_plugins();
        $active = self::activePlugins();
        $plugins = [];
        foreach ($installed as $file => $header) {
            $plugins[] = $this->software(UpdateKind::Extension, 'plugin', $file, $header, in_array($file, $active, true));
        }
        // An active plugin without its file: an update is replacing it.
        foreach (array_diff($active, array_keys($installed)) as $file) {
            $plugins[] = $this->software(UpdateKind::Extension, 'plugin', $file, [], true);
        }

        return $plugins;
    }

    /**
     * @return list<string> by their file, those a network runs on every site included
     */
    private static function activePlugins(): array
    {
        $ofTheSite = get_option('active_plugins', []);
        $ofTheNetwork = is_multisite() ? get_site_option('active_sitewide_plugins', []) : [];

        return array_values(array_unique(array_filter([
            ...(is_array($ofTheSite) ? array_values($ofTheSite) : []),
            ...(is_array($ofTheNetwork) ? array_keys($ofTheNetwork) : []),
        ], is_string(...))));
    }

    /**
     * @return list<Software>
     */
    private function themes(): array
    {
        $themes = [];
        foreach (array_unique([get_stylesheet(), get_template()]) as $slug) {
            $stylesheet = get_theme_root($slug) . '/' . $slug . '/style.css';
            $header = is_readable($stylesheet) ? get_file_data($stylesheet, ['Name' => 'Theme Name', 'Version' => 'Version'], 'theme') : [];
            $themes[] = $this->software(UpdateKind::Theme, 'theme', $slug, $header, true);
        }

        return $themes;
    }

    /**
     * @param 'core'|'plugin'|'theme'  $type   as WordPress names it
     * @param array<array-key, mixed> $header what its files say of it; nothing while an update replaces them
     */
    private function software(UpdateKind $kind, string $type, string $key, array $header, bool $active): Software
    {
        $name = $header['Name'] ?? null;
        $version = $header['Version'] ?? null;

        return new Software(
            $kind,
            $key,
            is_string($name) ? PlainText::of($name) : '',
            is_string($version) ? $version : null,
            $active,
            is_string($version) && $this->automatic->brought($type, $key, $version),
        );
    }
}
