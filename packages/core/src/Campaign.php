<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\Cms\Core;

use DeltaQa\Cms\Core\Model\Cms;

/**
 * The campaign parameters (`utm_*`) of a link a person opens at Delta-QA: the measure of Delta-QA reads them in the
 * address of the page, and so knows a visit, or an account, comes from the extension — and from which place of it.
 *
 * Each extension is its own campaign, named after its CMS; what both share (the core, the README of the repository)
 * is the campaign {@see SHARED}. Only the service of Delta-QA measures: the admin of a site linked to an On-Premise
 * installation adds nothing. The texts of the stores, of Packagist and of the repository are written by hand, with
 * the links {@see inStore()}, {@see inPackagist()} and {@see inReadme()} give: a test of the core compares them.
 */
final class Campaign
{
    /** The campaign of what the WordPress plugin and the Drupal module share. */
    public const SHARED = 'safe-updates';

    /** The connection window: the authorization of Delta-QA. */
    public const CONNECT = 'connect';

    /** « See in Delta-QA », beside the name of the linked site. */
    public const SEE_SITE = 'see-site';

    /** « See the verification », once its first photo is taken. */
    public const SEE_VERIFICATION = 'see-verification';

    /** « See in Delta-QA », when the verification could not finish. */
    public const SEE_FAILED_VERIFICATION = 'see-failed-verification';

    /** The notice of the admin, while a verification waits for a judgement. */
    public const NOTICE = 'notice';

    private function __construct(
        private readonly ?string $source,
        private readonly string $medium,
        private readonly string $name,
    ) {
    }

    /**
     * @param string $appUrl the address of Delta-QA the extension talks to: the campaign is said to its service only
     */
    public static function inAdmin(Cms $cms, string $appUrl): self
    {
        $service = strcasecmp(rtrim($appUrl, '/'), Endpoint::SAAS_URL) === 0;

        return new self($service ? self::cms($cms) : null, 'plugin', self::name($cms));
    }

    /**
     * The page of the extension in the store of its CMS.
     */
    public static function inStore(Cms $cms): self
    {
        return new self(self::cms($cms) . '.org', 'store', self::name($cms));
    }

    /**
     * A README of the repository on GitHub.
     *
     * @param Cms|null $cms the extension the README is about; none for the README of the repository
     */
    public static function inReadme(?Cms $cms = null): self
    {
        return new self('github', 'readme', self::name($cms));
    }

    /**
     * The page of a package on Packagist, its `homepage` among them.
     *
     * @param Cms|null $cms the extension of the package; none for the core
     */
    public static function inPackagist(?Cms $cms = null): self
    {
        return new self('packagist', 'composer', self::name($cms));
    }

    /**
     * @param string $content the place of the link, a word of the address: {@see CONNECT}, {@see NOTICE}…
     *
     * @return string the link with the parameters of the campaign; the ones it already carries are kept, a `utm_*`
     *                among them included
     *
     * @throws \InvalidArgumentException when the place is not a word of an address
     */
    public function link(string $url, string $content): string
    {
        if (preg_match('/^[a-z0-9][a-z0-9.-]*$/', $content) !== 1) {
            throw new \InvalidArgumentException('Not the place of a link: ' . $content);
        }
        if ($this->source === null) {
            return $url;
        }
        $fragmentAt = strpos($url, '#');
        $fragment = $fragmentAt === false ? '' : substr($url, $fragmentAt);
        $address = $fragmentAt === false ? $url : substr($url, 0, $fragmentAt);
        $queryAt = strpos($address, '?');
        parse_str($queryAt === false ? '' : substr($address, $queryAt + 1), $present);
        $added = array_diff_key([
            'utm_source' => $this->source,
            'utm_medium' => $this->medium,
            'utm_campaign' => $this->name,
            'utm_content' => $content,
        ], $present);
        if ($added === []) {
            return $url;
        }
        $joint = $queryAt === false ? '?' : (str_ends_with($address, '?') || str_ends_with($address, '&') ? '' : '&');

        return $address . $joint . http_build_query($added, '', '&', PHP_QUERY_RFC3986) . $fragment;
    }

    private static function name(?Cms $cms): string
    {
        return $cms === null ? self::SHARED : self::cms($cms);
    }

    private static function cms(Cms $cms): string
    {
        return match ($cms) {
            Cms::Wordpress => 'wordpress',
            Cms::Drupal => 'drupal',
        };
    }
}
