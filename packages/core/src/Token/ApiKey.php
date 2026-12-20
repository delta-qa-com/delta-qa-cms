<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Token;

/**
 * An API key of a workspace (`dqa_…`), for a site linked without the connection window. It never shows in a
 * dump.
 */
final class ApiKey implements TokenSource
{
    public function __construct(#[\SensitiveParameter] private readonly string $key)
    {
        if ($key === '') {
            throw new \InvalidArgumentException('An API key is not empty');
        }
    }

    public function accessToken(): string
    {
        return $this->key;
    }

    /**
     * @return array<string, string>
     */
    public function __debugInfo(): array
    {
        return ['key' => '[hidden]'];
    }
}
