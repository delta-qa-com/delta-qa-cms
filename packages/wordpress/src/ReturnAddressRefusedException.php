<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress;

/**
 * The admin of this site cannot receive the return of the connection window: {@see ReturnAddressPolicy}.
 */
final class ReturnAddressRefusedException extends \RuntimeException
{
}
