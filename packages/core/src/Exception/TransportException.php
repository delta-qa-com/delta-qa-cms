<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Exception;

/**
 * No answer arrived: the transport of the CMS raises it, keeping the failure of its client as the cause.
 */
final class TransportException extends DeltaQaException
{
}
