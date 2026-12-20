<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress;

/**
 * The IANA time zone of each offset WordPress offers in Settings > General (« UTC+5:30 »). Delta-QA visits the
 * pages in a named zone: an offset is named by a zone that keeps it all year, without summer time.
 *
 * A whole hour is named by its `Etc/GMT` zone, whose sign is the reverse of the offset. Some offsets are kept all
 * year by no zone of the IANA database: they are listed with null, and refused by name, as an offset WordPress
 * does not offer is.
 */
final class OffsetTimezones
{
    /**
     * Every offset WordPress offers, as `wp_timezone_string()` writes it, and its zone; null when no zone keeps
     * it all year.
     *
     * @var array<string, string|null>
     */
    public const BY_OFFSET = [
        '-12:00' => 'Etc/GMT+12',
        '-11:30' => null,
        '-11:00' => 'Etc/GMT+11',
        '-10:30' => null,
        '-10:00' => 'Etc/GMT+10',
        '-09:30' => 'Pacific/Marquesas',
        '-09:00' => 'Etc/GMT+9',
        '-08:30' => null,
        '-08:00' => 'Etc/GMT+8',
        '-07:30' => null,
        '-07:00' => 'Etc/GMT+7',
        '-06:30' => null,
        '-06:00' => 'Etc/GMT+6',
        '-05:30' => null,
        '-05:00' => 'Etc/GMT+5',
        '-04:30' => null,
        '-04:00' => 'Etc/GMT+4',
        '-03:30' => null,
        '-03:00' => 'Etc/GMT+3',
        '-02:30' => null,
        '-02:00' => 'Etc/GMT+2',
        '-01:30' => null,
        '-01:00' => 'Etc/GMT+1',
        '-00:30' => null,
        '+00:00' => 'UTC',
        '+00:30' => null,
        '+01:00' => 'Etc/GMT-1',
        '+01:30' => null,
        '+02:00' => 'Etc/GMT-2',
        '+02:30' => null,
        '+03:00' => 'Etc/GMT-3',
        '+03:30' => 'Asia/Tehran',
        '+04:00' => 'Etc/GMT-4',
        '+04:30' => 'Asia/Kabul',
        '+05:00' => 'Etc/GMT-5',
        '+05:30' => 'Asia/Kolkata',
        '+05:45' => 'Asia/Kathmandu',
        '+06:00' => 'Etc/GMT-6',
        '+06:30' => 'Asia/Yangon',
        '+07:00' => 'Etc/GMT-7',
        '+07:30' => null,
        '+08:00' => 'Etc/GMT-8',
        '+08:30' => null,
        '+08:45' => 'Australia/Eucla',
        '+09:00' => 'Etc/GMT-9',
        '+09:30' => 'Australia/Darwin',
        '+10:00' => 'Etc/GMT-10',
        '+10:30' => null,
        '+11:00' => 'Etc/GMT-11',
        '+11:30' => null,
        '+12:00' => 'Etc/GMT-12',
        '+12:45' => null,
        '+13:00' => 'Etc/GMT-13',
        '+13:45' => null,
        '+14:00' => 'Etc/GMT-14',
    ];

    /**
     * @param string $offset an offset as `wp_timezone_string()` writes it (`+05:30`)
     *
     * @return string the IANA zone that keeps it all year
     *
     * @throws UnnamedTimezoneException when no zone keeps it all year, or WordPress does not offer it
     */
    public static function zoneOf(string $offset): string
    {
        if (!array_key_exists($offset, self::BY_OFFSET)) {
            throw new UnnamedTimezoneException(esc_html(sprintf(
                'The time zone of the site is the offset %s, which WordPress does not offer: choose a city in Settings > General',
                $offset,
            )));
        }
        $zone = self::BY_OFFSET[$offset];
        if ($zone === null) {
            throw new UnnamedTimezoneException(esc_html(sprintf(
                'The time zone of the site is the offset %s, which no IANA zone keeps all year: choose a city in Settings > General',
                $offset,
            )));
        }

        return $zone;
    }
}
