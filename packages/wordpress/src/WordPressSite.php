<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress;

use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Model\Cms;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Model\SiteDeclarations;

/**
 * What WordPress says of this site: its address, and what the plugin declares to Delta-QA — its name, its
 * version, its language, its time zone.
 */
final class WordPressSite
{
    /**
     * @return string the address of the site, as visitors open it
     */
    public static function url(): string
    {
        return home_url('/');
    }

    /**
     * @throws UnnamedTimezoneException when the time zone of the site is an offset no IANA zone keeps all year
     */
    public static function declarations(): SiteDeclarations
    {
        $name = trim(wp_strip_all_tags(get_bloginfo('name')));

        return new SiteDeclarations(
            // A site may have no title: the screens of Delta-QA then name it by its address.
            $name === '' ? (string) wp_parse_url(self::url(), PHP_URL_HOST) : $name,
            Cms::Wordpress,
            get_bloginfo('version'),
            get_bloginfo('language'),
            self::timezone(),
        );
    }

    /**
     * The IANA time zone of the site. A site set to a city gives its zone; a site set to an offset gives the zone
     * that keeps it all year ({@see OffsetTimezones}).
     *
     * @throws UnnamedTimezoneException when no zone keeps the offset all year
     */
    public static function timezone(): string
    {
        $zone = wp_timezone_string();

        return preg_match('/^[+-]\d{2}:\d{2}$/', $zone) === 1 ? OffsetTimezones::zoneOf($zone) : $zone;
    }
}
