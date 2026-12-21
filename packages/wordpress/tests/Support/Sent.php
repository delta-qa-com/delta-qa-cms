<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress\Tests\Support;

/**
 * What WordPress sends — a JSON answer, a redirect —, then ends the request with: thrown by the test in its place.
 */
final class Sent extends \RuntimeException
{
    /**
     * @param array<array-key, mixed> $data
     */
    public function __construct(public readonly array $data)
    {
        parent::__construct('sent');
    }
}
