<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress;

use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Exception\DeltaQaException;

/**
 * The error log of the site: where a deferred task or a deletion says what no one is there to read. Never a token.
 */
final class ErrorLog
{
    public static function write(string $sentence): void
    {
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a deferred task can show nothing: the error log is where a failure is said.
        error_log('Delta-QA: ' . $sentence);
    }

    /**
     * A bug met where it must not stop WordPress.
     */
    public static function bug(\Throwable $bug): void
    {
        self::write($bug::class . ': ' . $bug->getMessage() . ' (' . $bug->getFile() . ':' . $bug->getLine() . ')');
    }

    public static function failure(DeltaQaException $failure): void
    {
        $cause = $failure->getPrevious();
        self::write($failure->getMessage() . ($cause === null ? '' : ' (' . $cause->getMessage() . ')'));
    }
}
