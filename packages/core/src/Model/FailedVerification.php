<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Model;

use DeltaQa\Cms\Core\Json\JsonObject;

/**
 * The latest verification of a site, when it could not finish and none has finished since.
 */
final class FailedVerification
{
    /**
     * @param string|null $code   why it could not finish; null when it was cancelled
     * @param string|null $ticket what the support asks for; null without one
     */
    public function __construct(
        public readonly string $id,
        public readonly \DateTimeImmutable $launchedAt,
        public readonly ?string $code,
        public readonly ?string $ticket,
    ) {
    }

    /**
     * @internal
     */
    public static function fromJson(JsonObject $json): self
    {
        return new self(
            $json->string('id'),
            $json->dateTime('launchedAt'),
            $json->optionalString('code'),
            $json->optionalString('ticket'),
        );
    }
}
