<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\Cms\Core\OAuth;

/**
 * Reads back what the CMS stored. A value missing is a refusal naming its key, never its value.
 *
 * @internal
 */
final class Stored
{
    /**
     * @param array<array-key, mixed> $stored
     */
    public static function string(#[\SensitiveParameter] array $stored, string $key): string
    {
        $value = $stored[$key] ?? null;
        if (!is_string($value) || $value === '') {
            throw new \InvalidArgumentException('The stored value ' . $key . ' is missing');
        }

        return $value;
    }

    /**
     * @param array<array-key, mixed> $stored
     */
    public static function int(#[\SensitiveParameter] array $stored, string $key): int
    {
        $value = $stored[$key] ?? null;
        if (!is_int($value)) {
            throw new \InvalidArgumentException('The stored value ' . $key . ' is missing');
        }

        return $value;
    }
}
