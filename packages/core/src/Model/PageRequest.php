<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Model;

/**
 * A page of the list the extension sends: Delta-QA visits it at each verification.
 */
final class PageRequest
{
    /**
     * @param string      $url      the absolute http or https address of the page
     * @param string|null $pageType its type as the CMS names it (« Page simple »); null when it has none
     */
    public function __construct(
        public readonly string $url,
        public readonly ?string $pageType,
        public readonly PageOrigin $origin,
    ) {
    }

    /**
     * @return array{url: string, origin: string, pageType?: string}
     */
    public function toJson(): array
    {
        $json = ['url' => $this->url, 'origin' => $this->origin->value];
        if ($this->pageType !== null) {
            $json['pageType'] = $this->pageType;
        }

        return $json;
    }
}
