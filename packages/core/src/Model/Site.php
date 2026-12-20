<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Model;

use DeltaQa\Cms\Core\Json\JsonObject;

/**
 * The state of a site, as Delta-QA holds it: what its CMS declared, its boxes, its last verification.
 */
final class Site
{
    /**
     * @param string                  $cms                    the CMS, as Delta-QA wrote it: the API may add a value
     * @param Verification|null       $lastVerification       null before the first verification
     * @param FailedVerification|null $lastFailedVerification null unless the latest verification could not finish
     */
    public function __construct(
        public readonly string $id,
        public readonly string $url,
        public readonly string $name,
        public readonly string $cms,
        public readonly string $cmsVersion,
        public readonly string $language,
        public readonly string $timezone,
        public readonly AutoVerify $autoVerify,
        public readonly ?Verification $lastVerification,
        public readonly ?FailedVerification $lastFailedVerification,
    ) {
    }

    /**
     * @internal
     */
    public static function fromJson(JsonObject $json): self
    {
        $last = $json->optionalObject('lastVerification');
        $failed = $json->optionalObject('lastFailedVerification');

        return new self(
            $json->string('id'),
            $json->string('url'),
            $json->string('name'),
            $json->string('cms'),
            $json->string('cmsVersion'),
            $json->string('language'),
            $json->string('timezone'),
            AutoVerify::fromJson($json->object('autoVerify')),
            $last === null ? null : Verification::fromJson($last),
            $failed === null ? null : FailedVerification::fromJson($failed),
        );
    }

    /**
     * @return int the pages « En attente » of the last verification: the number the admin shows
     */
    public function pendingPages(): int
    {
        return $this->lastVerification === null ? 0 : $this->lastVerification->pendingPages;
    }
}
