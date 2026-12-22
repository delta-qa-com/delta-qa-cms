<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress\Tests\Support;

/**
 * The time it is on the server of the tests: it stands still, and passes when a test says so.
 */
final class Time
{
    /** @var (\Closure(): void)|null what another request does while this one waits */
    public static ?\Closure $meanwhile = null;

    private static int $now = 0;

    public static function starts(): void
    {
        self::$now = (new \DateTimeImmutable('2026-12-18T10:00:00Z'))->getTimestamp();
        self::$meanwhile = null;
    }

    public static function waits(int $seconds): void
    {
        self::passes($seconds);
        if (self::$meanwhile !== null) {
            (self::$meanwhile)();
        }
    }

    public static function passes(int $seconds): void
    {
        self::$now += $seconds;
    }

    public static function now(): int
    {
        return self::$now;
    }
}
