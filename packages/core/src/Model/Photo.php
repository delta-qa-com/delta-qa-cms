<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Model;

/**
 * The latest photo of a page, in small: the image as Delta-QA sent it.
 */
final class Photo
{
    /**
     * @param string $bytes       the image
     * @param string $contentType its type, `image/jpeg`
     */
    public function __construct(
        public readonly string $bytes,
        public readonly string $contentType,
    ) {
    }
}
