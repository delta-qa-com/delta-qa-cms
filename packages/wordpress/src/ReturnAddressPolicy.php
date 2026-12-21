<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress;

/**
 * Whether the admin of this site can receive the return of the connection window. Delta-QA sends the browser back
 * only to an `https` address — or to `http` on this very computer (`localhost`, `127.0.0.1`, `[::1]`), for a site
 * under development. A site in plain `http` is refused before the window opens, with a message that says so: the
 * window would end on a refusal.
 *
 * This class holds the whole decision: to accept another address, change {@see accepts()} only.
 */
final class ReturnAddressPolicy
{
    private const LOOPBACK_HOSTS = ['localhost', '127.0.0.1', '[::1]', '::1'];

    public static function accepts(string $returnAddress): bool
    {
        $scheme = strtolower((string) wp_parse_url($returnAddress, PHP_URL_SCHEME));
        $host = strtolower((string) wp_parse_url($returnAddress, PHP_URL_HOST));
        if ($host === '') {
            return false;
        }

        return $scheme === 'https' || ($scheme === 'http' && in_array($host, self::LOOPBACK_HOSTS, true));
    }

    /**
     * @return string what the admin says when the site is refused
     */
    public static function refusal(): string
    {
        return __('Delta-QA can connect a site only when its admin opens in HTTPS, at an address that starts with https://. Ask your host to turn on HTTPS, then come back to this page.', 'delta-qa');
    }
}
