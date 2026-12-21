<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress\Tests\Unit;

use Brain\Monkey\Functions;
use DeltaQa\WordPress\SitePages;
use DeltaQa\WordPress\Tests\Support\WordPressTestCase;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Model\PageRequest;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * The pages the plugin proposes: one of each type the site publishes, each by its true type.
 */
final class SitePagesUnitTest extends WordPressTestCase
{
    /**
     * @param list<PageRequest> $pages
     *
     * @return list<array{url: string, origin: string, pageType?: string}>
     */
    private static function json(array $pages): array
    {
        return array_map(static fn (PageRequest $page): array => $page->toJson(), $pages);
    }

    #[Test]
    #[TestDox('a blog: the home page, its latest post, a plain page, the most used category — each by its true type')]
    public function blog(): void
    {
        $this->postTypes = [
            'post' => ['label' => 'Post', 'entries' => [12, 11]],
            'page' => ['label' => 'Page', 'entries' => [20]],
            'attachment' => ['label' => 'Media', 'entries' => [30]],
        ];
        $this->taxonomies = [
            'category' => ['label' => 'Category', 'terms' => [4]],
            'post_format' => ['label' => 'Format', 'terms' => [5]],
            'post_tag' => ['label' => 'Tag', 'terms' => []],
        ];

        self::assertSame([
            ['url' => 'https://shop.example/', 'origin' => 'EXTENSION', 'pageType' => 'Home page'],
            ['url' => 'https://shop.example/?p=12', 'origin' => 'EXTENSION', 'pageType' => 'Post'],
            ['url' => 'https://shop.example/?p=20', 'origin' => 'EXTENSION', 'pageType' => 'Plain page'],
            ['url' => 'https://shop.example/?category=4', 'origin' => 'EXTENSION', 'pageType' => 'Category'],
        ], self::json((new SitePages(false))->proposed()));
    }

    #[Test]
    #[TestDox('a WooCommerce shop: a product page, its category, the shop and the cart; the pages of WooCommerce are never a plain page')]
    public function shop(): void
    {
        $this->options = ['show_on_front' => 'page', 'page_on_front' => 2, 'page_for_posts' => 3];
        $this->postTypes = [
            'post' => ['label' => 'Post', 'entries' => []],
            'page' => ['label' => 'Page', 'entries' => [7, 2, 3, 8]],
            'product' => ['label' => 'Product', 'entries' => [40]],
            'event' => ['label' => 'Event', 'entries' => [50]],
        ];
        $this->taxonomies = ['product_cat' => ['label' => 'Category', 'terms' => [9]]];
        Functions\when('wc_get_page_id')->alias(static fn (string $page): int => match ($page) {
            'shop' => 5,
            'cart' => 7,
            'checkout' => 8,
            default => -1,
        });

        self::assertSame([
            ['url' => 'https://shop.example/', 'origin' => 'EXTENSION', 'pageType' => 'Home page'],
            ['url' => 'https://shop.example/?p=3', 'origin' => 'EXTENSION', 'pageType' => 'Posts page'],
            ['url' => 'https://shop.example/?p=40', 'origin' => 'EXTENSION', 'pageType' => 'Product page'],
            ['url' => 'https://shop.example/?p=50', 'origin' => 'EXTENSION', 'pageType' => 'Event'],
            ['url' => 'https://shop.example/?product_cat=9', 'origin' => 'EXTENSION', 'pageType' => 'Category'],
            ['url' => 'https://shop.example/?p=5', 'origin' => 'EXTENSION', 'pageType' => 'Shop'],
            ['url' => 'https://shop.example/?p=7', 'origin' => 'EXTENSION', 'pageType' => 'Cart'],
        ], self::json((new SitePages(true))->proposed()), 'pages 7 and 8 are the cart and the checkout, 2 and 3 home and posts: no plain page left');
    }

    #[Test]
    #[TestDox('a type registered with a label escaped for HTML is said in plain text')]
    public function labelsInPlainText(): void
    {
        // A plugin may register its labels through esc_html__(): « ' » and « & » come escaped.
        $this->postTypes = ['event' => ['label' => 'Événement d&#039;été', 'entries' => [50]]];
        $this->taxonomies = ['venue' => ['label' => 'Lieu &amp; date', 'terms' => [9]]];

        self::assertSame([
            ['url' => 'https://shop.example/', 'origin' => 'EXTENSION', 'pageType' => 'Home page'],
            ['url' => 'https://shop.example/?p=50', 'origin' => 'EXTENSION', 'pageType' => "Événement d'été"],
            ['url' => 'https://shop.example/?venue=9', 'origin' => 'EXTENSION', 'pageType' => 'Lieu & date'],
        ], self::json((new SitePages(false))->proposed()));
    }

    #[Test]
    #[TestDox('a site that publishes nothing yet proposes its home page alone; a draft page of posts is not proposed')]
    public function nothingPublished(): void
    {
        $this->options = ['show_on_front' => 'page', 'page_on_front' => 2, 'page_for_posts' => 3];
        $this->statuses = [3 => 'draft'];
        $this->postTypes = ['post' => ['label' => 'Post', 'entries' => []]];

        self::assertSame(
            [['url' => 'https://shop.example/', 'origin' => 'EXTENSION', 'pageType' => 'Home page']],
            self::json((new SitePages(false))->proposed()),
        );
    }

    #[Test]
    #[TestDox('an address proposed twice is proposed once, under its first type; a type without a name is proposed without one')]
    public function proposedOnce(): void
    {
        $this->postTypes = ['page' => ['label' => 'Page', 'entries' => [20]], 'thing' => ['label' => ' ', 'entries' => [60]]];
        Functions\when('get_permalink')->alias(fn (int $id): string => $id === 20 ? $this->home . '/' : $this->home . '/?p=' . $id);

        self::assertSame([
            ['url' => 'https://shop.example/', 'origin' => 'EXTENSION', 'pageType' => 'Home page'],
            ['url' => 'https://shop.example/?p=60', 'origin' => 'EXTENSION'],
        ], self::json((new SitePages(false))->proposed()));
    }

    #[Test]
    #[TestDox('a published entry WordPress gives no address for is a failure, never a page left out in silence')]
    public function noAddress(): void
    {
        $this->postTypes = ['post' => ['label' => 'Post', 'entries' => [12]]];
        Functions\when('get_permalink')->justReturn(false);

        $this->expectException(\UnexpectedValueException::class);
        (new SitePages(false))->proposed();
    }
}
