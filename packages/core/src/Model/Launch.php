<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Model;

use DeltaQa\Cms\Core\Json\JsonObject;

/**
 * A verification of the site is launched: it will run, or is running.
 */
final class Launch
{
    public function __construct(public readonly string $id)
    {
    }

    /**
     * @internal
     */
    public static function fromJson(JsonObject $json): self
    {
        return new self($json->string('id'));
    }
}
