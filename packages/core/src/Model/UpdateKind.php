<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Model;

/**
 * What an update moved: the CMS itself, one extension or more (a plugin, a module), or the theme. Each
 * kind has its box in {@see AutoVerify}.
 */
enum UpdateKind: string
{
    case Core = 'CORE';
    case Extension = 'EXTENSION';
    case Theme = 'THEME';
}
