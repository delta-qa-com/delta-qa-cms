<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress;

/**
 * The language of a region the plugin is not translated for: an admin in French of Canada, or in formal German, reads
 * the plugin in French or in German, rather than in English.
 */
final class RegionalLanguages
{
    /** The translation of the plugin each language is read in, by the code of the language. */
    private const TRANSLATIONS = ['ar' => 'ar', 'ary' => 'ar', 'de' => 'de_DE', 'es' => 'es_ES', 'fr' => 'fr_FR', 'pt' => 'pt_BR'];

    /**
     * @param mixed $file   the translations WordPress is about to load: `…/delta-qa-fr_CA.mo`
     * @param mixed $domain the text domain they are those of
     *
     * @return mixed the nearest translation of the plugin when that region has none, the same file otherwise
     */
    public static function nearest(mixed $file, mixed $domain): mixed
    {
        if ($domain !== 'delta-qa' || !is_string($file) || is_readable($file) || preg_match('~^(.*/delta-qa-)([a-z]+)[^/]*\.mo$~', $file, $parts) !== 1) {
            return $file;
        }
        $nearest = $parts[1] . (self::TRANSLATIONS[$parts[2]] ?? '') . '.mo';

        return is_readable($nearest) ? $nearest : $file;
    }
}
