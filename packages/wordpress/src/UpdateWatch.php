<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress;

use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Model\UpdateItem;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Model\UpdateKind;

/**
 * Watches the updates of this site — of WordPress, of its plugins, of its theme —, made in the admin (bulk updates
 * included) or by WordPress itself, and hands what moved to {@see UpdateDelivery}, which says it from WP-Cron.
 *
 * Every update is said, whatever the boxes: Delta-QA keeps them and decides. An update WordPress makes by itself
 * passes through the hooks of the admin too, under its own skin: it is said once, by
 * `automatic_updates_complete`, as automatic. The version before is noted just before each package is
 * installed; the version after is read once the update is done. An update that moved nothing is not said.
 */
final class UpdateWatch
{
    private const WORDPRESS = 'WordPress';

    /** @var array<string, array{name: string, version: string}> what each package was, by `plugin:<file>` or `theme:<slug>` */
    private array $before = [];

    private ?string $coreAfter = null;

    public function __construct(private readonly UpdateDelivery $delivery)
    {
    }

    public function register(): void
    {
        add_filter('upgrader_pre_install', [$this, 'noteBefore'], 10, 2);
        // Before the screen of WordPress that may follow, at the default priority.
        add_action('_core_updated_successfully', [$this, 'noteCoreAfter'], 9, 1);
        add_action('upgrader_process_complete', [$this, 'updatedInTheAdmin'], 10, 2);
        add_action('automatic_updates_complete', [$this, 'updatedByWordPress'], 10, 1);
    }

    /**
     * Notes a plugin or a theme as it is, before its package replaces it.
     *
     * @param mixed $response  what the filter carries, unchanged
     * @param mixed $hookExtra what WordPress says of the package
     */
    public function noteBefore(mixed $response, mixed $hookExtra = []): mixed
    {
        if (!is_array($hookExtra)) {
            return $response;
        }
        if (is_string($hookExtra['plugin'] ?? null)) {
            $this->before['plugin:' . $hookExtra['plugin']] = self::plugin($hookExtra['plugin']);
        } elseif (is_string($hookExtra['theme'] ?? null)) {
            $this->before['theme:' . $hookExtra['theme']] = self::theme($hookExtra['theme']);
        }

        return $response;
    }

    public function noteCoreAfter(mixed $version): void
    {
        if (is_string($version)) {
            $this->coreAfter = $version;
        }
    }

    /**
     * An update made in the admin — one package, or several at once.
     *
     * @param mixed $hookExtra what WordPress says of the update
     */
    public function updatedInTheAdmin(mixed $upgrader, mixed $hookExtra = []): void
    {
        if (!is_array($hookExtra) || ($hookExtra['action'] ?? null) !== 'update' || self::automatic($upgrader)) {
            return;
        }
        match ($hookExtra['type'] ?? null) {
            'core' => $this->said(UpdateKind::Core, false, $this->coreAfter === null ? [] : [$this->core($this->coreAfter)]),
            'plugin' => $this->said(UpdateKind::Extension, false, $this->moved('plugin', self::names($hookExtra, 'plugins', 'plugin'))),
            'theme' => $this->said(UpdateKind::Theme, false, $this->moved('theme', self::names($hookExtra, 'themes', 'theme'))),
            default => null,
        };
    }

    /**
     * The updates WordPress made by itself, all at once: each that succeeded.
     *
     * @param mixed $results by type, the result of each update
     */
    public function updatedByWordPress(mixed $results): void
    {
        if (!is_array($results)) {
            return;
        }
        $core = [];
        foreach (self::results($results, 'core') as $result) {
            if (is_string($result->result ?? null)) {
                $core[] = $this->core($result->result);
            }
        }
        $this->said(UpdateKind::Core, true, $core);
        $this->said(UpdateKind::Extension, true, $this->moved('plugin', self::succeeded($results, 'plugin')));
        $this->said(UpdateKind::Theme, true, $this->moved('theme', self::succeeded($results, 'theme')));
    }

    /**
     * @param list<UpdateItem> $items
     */
    private function said(UpdateKind $kind, bool $automatic, array $items): void
    {
        if ($items !== []) {
            $this->delivery->plan($kind, $automatic, $items);
        }
    }

    /**
     * The version of WordPress that runs this request is the one before: the update does not change it.
     */
    private function core(string $after): UpdateItem
    {
        return new UpdateItem(self::WORDPRESS, get_bloginfo('version'), $after);
    }

    /**
     * @param 'plugin'|'theme' $type
     * @param list<string>     $names the plugins by their file, the themes by their slug
     *
     * @return list<UpdateItem> each that changed version, from what was noted before its package
     */
    private function moved(string $type, array $names): array
    {
        $items = [];
        foreach ($names as $name) {
            $before = $this->before[$type . ':' . $name] ?? null;
            $after = $type === 'plugin' ? self::plugin($name) : self::theme($name);
            if ($before === null) {
                $this->delivery->fail($after['name'] . ' → ' . $after['version'], __('WordPress did not give the plugin the version from before the update. Your site is not affected.', 'delta-qa'), new \UnexpectedValueException('No version noted before the update of ' . $type . ' ' . $name));
                continue;
            }
            if ($before['version'] !== $after['version']) {
                $items[] = new UpdateItem($after['name'], $before['version'], $after['version']);
            }
        }

        return $items;
    }

    /**
     * @return array{name: string, version: string}
     */
    private static function plugin(string $file): array
    {
        if (!function_exists('get_plugin_data')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        $data = get_plugin_data(WP_PLUGIN_DIR . '/' . $file, false, false);

        return ['name' => $data['Name'] !== '' ? $data['Name'] : $file, 'version' => $data['Version']];
    }

    /**
     * @return array{name: string, version: string}
     */
    private static function theme(string $slug): array
    {
        $theme = wp_get_theme($slug);
        $name = PlainText::of($theme->get('Name'));
        $version = $theme->get('Version');

        return ['name' => $name !== '' ? $name : $slug, 'version' => $version];
    }

    private static function automatic(mixed $upgrader): bool
    {
        return is_object($upgrader) && isset($upgrader->skin) && $upgrader->skin instanceof \Automatic_Upgrader_Skin;
    }

    /**
     * @param array<array-key, mixed> $hookExtra
     *
     * @return list<string>
     */
    private static function names(array $hookExtra, string $bulk, string $single): array
    {
        $names = $hookExtra[$bulk] ?? (isset($hookExtra[$single]) ? [$hookExtra[$single]] : []);

        return is_array($names) ? array_values(array_filter($names, 'is_string')) : [];
    }

    /**
     * @param array<array-key, mixed> $results
     *
     * @return list<object>
     */
    private static function results(array $results, string $type): array
    {
        $ofType = $results[$type] ?? [];

        return is_array($ofType) ? array_values(array_filter($ofType, 'is_object')) : [];
    }

    /**
     * @param array<array-key, mixed> $results
     *
     * @return list<string> the plugins by their file, or the themes by their slug, whose update succeeded
     */
    private static function succeeded(array $results, string $type): array
    {
        $names = [];
        foreach (self::results($results, $type) as $result) {
            $item = $result->item ?? null;
            if (($result->result ?? null) === true && is_object($item) && is_string($item->{$type} ?? null)) {
                $names[] = $item->{$type};
            }
        }

        return $names;
    }
}
