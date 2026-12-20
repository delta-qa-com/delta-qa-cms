<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress;

/**
 * The connection window came back, but this person started no connection — or started it more than
 * {@see Linking::PENDING_SECONDS} seconds ago, or the window already came back once.
 */
final class NoAuthorizationUnderWayException extends \RuntimeException
{
}
