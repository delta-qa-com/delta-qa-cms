<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Exception;

/**
 * The authorization server answered an OAuth error (RFC 6749 § 5.2, RFC 7591 § 3.2.2), or sent the browser back
 * with one (`access_denied` when the person refused).
 */
final class OAuthErrorException extends DeltaQaException
{
    public function __construct(public readonly string $error, public readonly ?string $description)
    {
        parent::__construct('The authorization server answered ' . $error
            . ($description === null ? '' : ': ' . $description));
    }
}
