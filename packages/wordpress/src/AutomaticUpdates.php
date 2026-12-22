<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress;

/**
 * The versions WordPress installed by itself: Delta-QA writes to the owner of the site for those only, no one being in
 * the admin to see what changed.
 *
 * WordPress names each one just before it installs it. What is noted is that version: an update a person makes later
 * brings another one. A person may install the same one too, after WordPress failed to, or once another one took its
 * place: it is forgotten then.
 */
final class AutomaticUpdates
{
    /** Common to the sites of a network, as the files are. */
    private const OPTION = 'delta_qa_automatic';

    public function register(): void
    {
        add_action('pre_auto_update', [$this, 'note'], 10, 2);
        // Once they are told ({@see UpdateWatch}): one that failed may have moved the site all the same.
        add_action('automatic_updates_complete', [$this, 'forgetTheFailed'], 20);
    }

    /**
     * Reads nothing but what WordPress gives: the plugin itself may be what is updated.
     *
     * @param mixed $type `core`, `plugin`, `theme` or `translation`
     * @param mixed $item what WordPress is about to install
     */
    public function note(mixed $type, mixed $item): void
    {
        $version = is_object($item) ? ($type === 'core' ? $item->version ?? null : $item->new_version ?? null) : null;
        $key = self::key($type, $item);
        if (!is_string($type) || $key === null || !is_string($version)) {
            return;
        }
        $noted = self::noted();
        $noted[$type][$key] = ['version' => $version, 'seen' => false];
        update_site_option(self::OPTION, $noted);
    }

    /**
     * WordPress has ended: what it could not install, or took back, is no longer expected from it.
     *
     * @param mixed $results by type of update, each `{item, result, name, messages}`: the result of one installed is
     *                       true, or the new version of WordPress itself
     */
    public function forgetTheFailed(mixed $results): void
    {
        $noted = self::noted();
        foreach (is_array($results) ? array_filter($results, is_array(...)) : [] as $type => $updates) {
            foreach (array_filter($updates, is_object(...)) as $update) {
                $result = $update->result ?? null;
                if ($result !== true && !is_string($result)) {
                    unset($noted[$type][self::key($type, $update->item ?? null) ?? '']);
                }
            }
        }
        update_site_option(self::OPTION, $noted);
    }

    /**
     * @param 'core'|'plugin'|'theme' $type
     * @param string                  $key     the file of a plugin, the slug of a theme, `wordpress`
     * @param string                  $version the version its files say now
     *
     * @return bool whether WordPress installed it by itself
     */
    public function brought(string $type, string $key, string $version): bool
    {
        $noted = self::noted();
        $expected = $noted[$type][$key] ?? null;
        if (!is_array($expected)) {
            return false;
        }
        $brought = ($expected['version'] ?? null) === $version;
        $seen = ($expected['seen'] ?? null) === true;
        if ($brought && !$seen) {
            $noted[$type][$key] = ['seen' => true] + $expected;
            update_site_option(self::OPTION, $noted);
        }
        if ($seen && !$brought) {
            // Another version took its place.
            unset($noted[$type][$key]);
            update_site_option(self::OPTION, $noted);
        }

        return $brought;
    }

    public static function forget(): void
    {
        delete_site_option(self::OPTION);
    }

    /**
     * @param mixed $type `core`, `plugin`, `theme` or `translation`
     * @param mixed $item what WordPress installs
     *
     * @return string|null the key of a piece of software, as {@see brought()} takes it; null for anything else
     */
    public static function key(mixed $type, mixed $item): ?string
    {
        $key = is_object($item)
            ? match ($type) {
                'core' => 'wordpress', // phpcs:ignore WordPress.WP.CapitalPDangit.MisspelledInText -- a key, not a text.
                'plugin' => $item->plugin ?? null,
                'theme' => $item->theme ?? null,
                default => null,
            }
            : null;

        return is_string($key) ? $key : null;
    }

    /**
     * @return array<array-key, array<array-key, mixed>>
     */
    private static function noted(): array
    {
        $noted = get_site_option(self::OPTION, []);

        return is_array($noted) ? array_filter($noted, is_array(...)) : [];
    }
}
