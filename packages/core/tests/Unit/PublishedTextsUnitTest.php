<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Tests\Unit;

use DeltaQa\Cms\Core\Campaign;
use DeltaQa\Cms\Core\Model\Cms;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The texts a store, Packagist or the repository publishes are written by hand: each link to Delta-QA they carry is the one
 * {@see Campaign} gives for where it is published.
 */
final class PublishedTextsUnitTest extends TestCase
{
    private const REPOSITORY = __DIR__ . '/../../../../';

    /**
     * @return iterable<string, array{string, Campaign}>
     */
    public static function texts(): iterable
    {
        yield 'the readme of WordPress.org' => ['packages/wordpress/readme.txt', Campaign::inStore(Cms::Wordpress)];
        yield 'the headers of the plugin' => ['packages/wordpress/delta-qa.php', Campaign::inStore(Cms::Wordpress)];
        yield 'the headers of the plugin, in French' => ['packages/wordpress/languages/delta-qa-fr_FR.po', Campaign::inStore(Cms::Wordpress)];
        yield 'the project page of Drupal.org' => ['.drupal-org/project-page.md', Campaign::inStore(Cms::Drupal)];
        yield 'the README of the repository' => ['README.md', Campaign::inReadme()];
        yield 'the README of the Drupal module' => ['packages/drupal/README.md', Campaign::inReadme(Cms::Drupal)];
        yield 'the package of the core on Packagist' => ['packages/core/composer.json', Campaign::inPackagist()];
        yield 'the package of the plugin on Packagist' => ['packages/wordpress/composer.json', Campaign::inPackagist(Cms::Wordpress)];
        yield 'the package of the module on Packagist' => ['packages/drupal/composer.json', Campaign::inPackagist(Cms::Drupal)];
    }

    #[DataProvider('texts')]
    public function testEachLinkToDeltaQaSaysWhereItIsPublished(string $file, Campaign $campaign): void
    {
        $text = file_get_contents(self::REPOSITORY . $file);
        self::assertIsString($text);
        // An address quoted as code is a name, not a link a person opens.
        $text = (string) preg_replace(['/`[^`\n]+`/', '#<code>.*?</code>#s'], '', $text);
        preg_match_all('#https?://(?:[a-z0-9-]+\.)*delta-qa\.com\b[^\s<>"\'()\[\]`|]*#i', $text, $links);

        self::assertNotEmpty($links[0], $file . ' links to Delta-QA nowhere');
        foreach ($links[0] as $link) {
            $query = (string) parse_url($link, PHP_URL_QUERY);
            parse_str($query, $parameters);
            $content = $parameters['utm_content'] ?? null;
            self::assertIsString($content, $link . ' in ' . $file . ' does not say its place');
            self::assertSame($campaign->link(self::withoutCampaign($link), $content), $link, 'in ' . $file);
        }
    }

    /**
     * @return iterable<string, array{string, Cms}>
     */
    public static function storePages(): iterable
    {
        yield 'the readme of WordPress.org' => ['packages/wordpress/readme.txt', Cms::Wordpress];
        yield 'the project page of Drupal.org' => ['.drupal-org/project-page.md', Cms::Drupal];
    }

    #[DataProvider('storePages')]
    public function testTheStorePageLinksToThePlansWithItsCampaign(string $file, Cms $cms): void
    {
        $text = file_get_contents(self::REPOSITORY . $file);
        self::assertIsString($text);

        self::assertStringContainsString(
            Campaign::inStore($cms)->link('https://delta-qa.com/pricing', 'pricing'),
            $text,
            $file . ' does not link to the plans'
        );
    }

    private static function withoutCampaign(string $link): string
    {
        $fragmentAt = strpos($link, '#');
        $fragment = $fragmentAt === false ? '' : substr($link, $fragmentAt);
        $address = $fragmentAt === false ? $link : substr($link, 0, $fragmentAt);
        [$base, $query] = array_pad(explode('?', $address, 2), 2, '');
        $kept = array_filter(explode('&', $query), static fn (string $pair): bool => $pair !== '' && !str_starts_with($pair, 'utm_'));

        return $base . ($kept === [] ? '' : '?' . implode('&', $kept)) . $fragment;
    }
}
