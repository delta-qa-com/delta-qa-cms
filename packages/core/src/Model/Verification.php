<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Model;

use DeltaQa\Cms\Core\Json\JsonObject;

/**
 * The last finished verification of a site.
 */
final class Verification
{
    /**
     * @param int          $pendingPages its pages « En attente »: a difference no one has judged yet
     * @param string       $url          where a person opens it in Delta-QA
     * @param list<string> $launches     the updates that launched it, in the order received, one line each as
     *                                   its extension named it (`WooCommerce 9.4 → 9.5, Yoast SEO 24.0 → 24.1`);
     *                                   empty when only « Vérifier maintenant » launched it
     */
    public function __construct(
        public readonly string $id,
        public readonly \DateTimeImmutable $completedAt,
        public readonly int $pendingPages,
        public readonly string $url,
        public readonly array $launches,
    ) {
    }

    /**
     * @internal
     */
    public static function fromJson(JsonObject $json): self
    {
        return new self($json->string('id'), $json->dateTime('completedAt'), $json->int('pendingPages'), $json->string('url'), $json->stringList('launches'));
    }

    /**
     * @return bool whether it waits for a person's judgement — what the notice of the admin shows
     */
    public function isPending(): bool
    {
        return $this->pendingPages > 0;
    }
}
