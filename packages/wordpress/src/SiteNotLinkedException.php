<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress;

/**
 * A call to Delta-QA about this site, while the site is not linked: no one connected it, or Delta-QA no longer holds
 * it.
 */
final class SiteNotLinkedException extends \LogicException
{
}
