<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress;

/**
 * The connection window came back, but this person opened none, opened it too long ago, or it already came back once
 * ({@see ConnectionWindow}).
 */
final class NoAuthorizationUnderWayException extends \RuntimeException
{
}
