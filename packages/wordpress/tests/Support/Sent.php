<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress\Tests\Support;

/**
 * What WordPress sends — a JSON answer, a redirect, a refusal —, then ends the request with: thrown in its place.
 */
final class Sent extends \RuntimeException
{
    /**
     * @param mixed $body the address of a redirect, the JSON answer, the sentence of a refusal
     */
    public function __construct(
        public readonly int $status,
        public readonly mixed $body,
    ) {
        parent::__construct('sent');
    }

    public function text(): string
    {
        return is_string($this->body) ? $this->body : throw new \LogicException('What was sent is no text');
    }

    /**
     * @return array<array-key, mixed>
     */
    public function json(): array
    {
        return is_array($this->body) ? $this->body : throw new \LogicException('What was sent is no JSON');
    }
}
