<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress;

use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Exception\DeltaQaException;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Failure\FailureKind;

/**
 * The time zone of the site is an offset that no IANA zone keeps all year (`+10:30`), or one WordPress does not
 * offer: Delta-QA visits the pages in a named zone ({@see OffsetTimezones}). The person chooses a city in
 * Settings > General.
 */
final class UnnamedTimezoneException extends DeltaQaException
{
    public function kind(): FailureKind
    {
        return FailureKind::Refused;
    }
}
