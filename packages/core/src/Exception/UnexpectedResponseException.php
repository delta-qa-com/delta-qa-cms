<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Exception;

/**
 * An answer arrived that the contract does not describe: a status it does not list, a body that is not the
 * expected JSON, a mandatory field missing or of another type.
 */
final class UnexpectedResponseException extends DeltaQaException
{
    public function __construct(string $message, public readonly int $status, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
