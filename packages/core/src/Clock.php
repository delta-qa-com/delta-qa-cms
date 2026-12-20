<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\Cms\Core;

/**
 * The present, given to what decides when an access token expires.
 */
interface Clock
{
    public function now(): \DateTimeImmutable;
}
