<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Model;

/**
 * The site Delta-QA linked: its identifier, named in every later call.
 */
final class CreatedSite
{
    /**
     * @param bool $created true when the site was created; false when the workspace already held a site at this
     *                      address (an extension installed again), whose boxes and pages are kept
     */
    public function __construct(public readonly string $id, public readonly bool $created)
    {
    }
}
