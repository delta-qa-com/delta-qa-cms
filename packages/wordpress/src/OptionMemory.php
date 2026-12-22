<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress;

use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Link\Kept;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Link\MemoryInterface;

/**
 * What the plugin remembers, each in an option of the site.
 */
final class OptionMemory implements MemoryInterface
{
    /** What every page of the admin reads comes with the options WordPress loads anyway. */
    private const ON_EVERY_PAGE = [Kept::Site, Kept::Judgement];

    public function read(Kept $what): ?array
    {
        $kept = get_option(self::option($what), null);

        return is_array($kept) ? $kept : null;
    }

    public function refresh(): void
    {
        SiteOptions::refresh(...array_map(self::option(...), Kept::cases()));
    }

    public function write(Kept $what, array $value): void
    {
        SiteOptions::write(self::option($what), $value, in_array($what, self::ON_EVERY_PAGE, true));
    }

    public function forget(Kept $what): void
    {
        SiteOptions::delete(self::option($what));
    }

    private static function option(Kept $what): string
    {
        return 'delta_qa_' . $what->value;
    }
}
