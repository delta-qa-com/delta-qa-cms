<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress;

/**
 * The options of the plugin, written and deleted as the database holds them now.
 *
 * WordPress trusts what this request has read, or what a persistent object cache shares: it writes nothing over an
 * option another request has deleted since, keeps the copy of one that is gone, and may take for absent one that is
 * there. What it holds of an option is dropped before the option is changed.
 */
final class SiteOptions
{
    /**
     * Forgets what WordPress holds of these options: they are read in the database next.
     *
     * So are the site, loaded with every page, and its connection with it: this request never holds the site of one link
     * and the connection of another.
     */
    public static function refresh(string ...$options): void
    {
        wp_cache_delete_multiple(['alloptions', 'notoptions', OptionConnectionStore::OPTION, ...$options], 'options');
    }

    /**
     * @param bool $onEveryPage whether WordPress loads it with every page
     */
    public static function write(string $option, mixed $value, bool $onEveryPage): void
    {
        self::refresh($option);
        update_option($option, $value, $onEveryPage);
    }

    public static function delete(string $option): void
    {
        self::refresh($option);
        delete_option($option);
    }
}
