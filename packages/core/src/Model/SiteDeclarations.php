<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Model;

/**
 * What the CMS of the site declares: its name, its CMS and version, its language and time zone. Delta-QA visits
 * the pages in that language and time zone. Delta-QA judges each value; the core sends them as they are.
 */
final class SiteDeclarations
{
    /**
     * @param string $language a BCP 47 language, as the CMS declares it (`fr-FR`)
     * @param string $timezone an IANA time zone, as the CMS declares it (`Europe/Paris`)
     */
    public function __construct(
        public readonly string $name,
        public readonly Cms $cms,
        public readonly string $cmsVersion,
        public readonly string $language,
        public readonly string $timezone,
    ) {
    }

    /**
     * @return array{name: string, cms: string, cmsVersion: string, language: string, timezone: string}
     */
    public function toJson(): array
    {
        return [
            'name' => $this->name,
            'cms' => $this->cms->value,
            'cmsVersion' => $this->cmsVersion,
            'language' => $this->language,
            'timezone' => $this->timezone,
        ];
    }
}
