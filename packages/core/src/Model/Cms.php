<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Model;

/**
 * The CMS that runs the site.
 */
enum Cms: string
{
    case Wordpress = 'WORDPRESS';
    case Drupal = 'DRUPAL';
}
