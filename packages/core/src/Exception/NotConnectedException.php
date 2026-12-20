<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Exception;

/**
 * The site holds no connection to Delta-QA: no one has connected it yet, or it was disconnected.
 */
final class NotConnectedException extends DeltaQaException
{
}
