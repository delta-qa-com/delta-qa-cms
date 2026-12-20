<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Http;

/**
 * The answer a transport received, whatever its status.
 */
final class HttpResponse
{
    /** @var array<string, string> */
    private readonly array $headers;

    /**
     * @param array<string, string> $headers by their name, in any case
     */
    public function __construct(
        public readonly int $status,
        array $headers,
        public readonly string $body,
    ) {
        $this->headers = array_change_key_case($headers, CASE_LOWER);
    }

    /**
     * @return string|null the value of the header, its name in any case; null when the answer has none
     */
    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }
}
