<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Exception;

/**
 * Delta-QA answered an error code this version of the core does not know yet: the API adds codes without a
 * new version. {@see ApiException::$errorCode} names it.
 */
final class UnknownApiErrorException extends ApiException
{
}
