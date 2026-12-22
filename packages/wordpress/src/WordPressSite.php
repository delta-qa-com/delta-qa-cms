<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress;

use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Link\SiteDescriptionInterface;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Model\Cms;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Model\SiteDeclarations;

/**
 * What WordPress says of this site: its address, its pages, and what the plugin declares to Delta-QA — its name, its
 * version, its language, its time zone.
 */
final class WordPressSite implements SiteDescriptionInterface
{
    public function address(): ?string
    {
        $home = get_option('home');

        return is_string($home) && is_string(wp_parse_url($home, PHP_URL_HOST)) ? $home : null;
    }

    public function url(): string
    {
        return home_url('/');
    }

    /**
     * @throws UnnamedTimezoneException when the time zone of the site is an offset no IANA zone keeps all year
     */
    public function declarations(): SiteDeclarations
    {
        $title = PlainText::of(get_bloginfo('name'));

        return new SiteDeclarations(
            // A site may have no title: the screens of Delta-QA then name it by its address.
            $title === '' ? (string) wp_parse_url($this->url(), PHP_URL_HOST) : $title,
            Cms::Wordpress,
            InstalledSoftware::wordpressVersion(),
            self::language(),
            self::timezone(),
        );
    }

    public function pages(): array
    {
        return SitePages::ofThisSite($this->url())->proposed();
    }

    /**
     * @return string the language the pages say they are in — the one of the site: the admin is in the language of the
     *                person
     */
    private static function language(): string
    {
        $switched = switch_to_locale(get_locale());
        try {
            return get_bloginfo('language');
        } finally {
            if ($switched) {
                restore_previous_locale();
            }
        }
    }

    /**
     * The IANA time zone of the site. A site set to a city gives its zone; a site set to an offset gives the zone
     * that keeps it all year ({@see OffsetTimezones}).
     *
     * @throws UnnamedTimezoneException when no zone keeps the offset all year
     */
    private static function timezone(): string
    {
        $zone = wp_timezone_string();

        return preg_match('/^[+-]\d{2}:\d{2}$/', $zone) === 1 ? OffsetTimezones::zoneOf($zone) : $zone;
    }
}
