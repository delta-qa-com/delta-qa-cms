<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Model;

use DeltaQa\Cms\Core\Json\JsonObject;

/**
 * A page Delta-QA visits for a site, as it holds it.
 */
final class Page
{
    /**
     * @param string|null $pageType null when it has none
     * @param string      $origin   who put it in the list, as Delta-QA wrote it: the API may add a value
     */
    public function __construct(
        public readonly string $url,
        public readonly ?string $pageType,
        public readonly string $origin,
        public readonly \DateTimeImmutable $addedAt,
    ) {
    }

    /**
     * @internal
     */
    public static function fromJson(JsonObject $json): self
    {
        return new self(
            $json->string('url'),
            $json->optionalString('pageType'),
            $json->string('origin'),
            $json->dateTime('addedAt'),
        );
    }

    /**
     * @return PageRequest the page as a list sends it again, to add or remove another one
     *
     * @throws \ValueError when its origin is a value this version of the core does not know
     */
    public function toRequest(): PageRequest
    {
        return new PageRequest($this->url, $this->pageType, PageOrigin::from($this->origin));
    }
}
