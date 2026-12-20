<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Model;

/**
 * Who put a page in the list: the extension proposed it, or a person added it.
 */
enum PageOrigin: string
{
    case Extension = 'EXTENSION';
    case Person = 'PERSON';
}
