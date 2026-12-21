<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress;

/**
 * A text of the site as a person wrote it. WordPress keeps the title of the site escaped for HTML, a theme name
 * passes through wp_kses(), a label may be registered through esc_html__(): what leaves for Delta-QA is plain text,
 * never HTML.
 */
final class PlainText
{
    /**
     * @return string the text, its tags removed, its entities decoded, trimmed
     */
    public static function of(string $html): string
    {
        return trim(wp_specialchars_decode(wp_strip_all_tags($html), ENT_QUOTES));
    }
}
