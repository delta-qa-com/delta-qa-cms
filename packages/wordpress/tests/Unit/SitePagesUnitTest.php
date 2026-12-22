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
    private const HOME = 'https://gooddeal.example/';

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
            ['url' => 'https://gooddeal.example/', 'origin' => 'EXTENSION', 'pageType' => 'Home page'],
            ['url' => 'https://gooddeal.example/?p=12', 'origin' => 'EXTENSION', 'pageType' => 'Blog post'],
            ['url' => 'https://gooddeal.example/?p=20', 'origin' => 'EXTENSION', 'pageType' => 'Page'],
            ['url' => 'https://gooddeal.example/?category=4', 'origin' => 'EXTENSION', 'pageType' => 'Category'],
        ], self::json((new SitePages(self::HOME, false))->proposed()));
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
            ['url' => 'https://gooddeal.example/', 'origin' => 'EXTENSION', 'pageType' => 'Home page'],
            ['url' => 'https://gooddeal.example/?p=3', 'origin' => 'EXTENSION', 'pageType' => 'Blog page'],
            ['url' => 'https://gooddeal.example/?p=40', 'origin' => 'EXTENSION', 'pageType' => 'Product page'],
            ['url' => 'https://gooddeal.example/?p=50', 'origin' => 'EXTENSION', 'pageType' => 'Event'],
            ['url' => 'https://gooddeal.example/?product_cat=9', 'origin' => 'EXTENSION', 'pageType' => 'Category'],
            ['url' => 'https://gooddeal.example/?p=5', 'origin' => 'EXTENSION', 'pageType' => 'Shop'],
            ['url' => 'https://gooddeal.example/?p=7', 'origin' => 'EXTENSION', 'pageType' => 'Cart'],
        ], self::json((new SitePages(self::HOME, true))->proposed()), 'pages 7 and 8 are the cart and the checkout, 2 and 3 home and posts: no other page left');
    }

    #[Test]
    #[TestDox('a type registered with a label escaped for HTML is said in plain text')]
    public function labelsInPlainText(): void
    {
        // A plugin may register its labels through esc_html__(): « ' » and « & » come escaped.
        $this->postTypes = ['event' => ['label' => 'Événement d&#039;été', 'entries' => [50]]];
        $this->taxonomies = ['venue' => ['label' => 'Lieu &amp; date', 'terms' => [9]]];

        self::assertSame([
            ['url' => 'https://gooddeal.example/', 'origin' => 'EXTENSION', 'pageType' => 'Home page'],
            ['url' => 'https://gooddeal.example/?p=50', 'origin' => 'EXTENSION', 'pageType' => "Événement d'été"],
            ['url' => 'https://gooddeal.example/?venue=9', 'origin' => 'EXTENSION', 'pageType' => 'Lieu & date'],
        ], self::json((new SitePages(self::HOME, false))->proposed()));
    }

    #[Test]
    #[TestDox('a site that publishes nothing yet proposes its home page alone; a draft page of posts is not proposed')]
    public function nothingPublished(): void
    {
        $this->options = ['show_on_front' => 'page', 'page_on_front' => 2, 'page_for_posts' => 3];
        $this->statuses = [3 => 'draft'];
        $this->postTypes = ['post' => ['label' => 'Post', 'entries' => []]];

        self::assertSame(
            [['url' => 'https://gooddeal.example/', 'origin' => 'EXTENSION', 'pageType' => 'Home page']],
            self::json((new SitePages(self::HOME, false))->proposed()),
        );
    }

    #[Test]
    #[TestDox('an address proposed twice is proposed once, under its first type; a type without a name is proposed without one')]
    public function proposedOnce(): void
    {
        $this->postTypes = ['page' => ['label' => 'Page', 'entries' => [20]], 'thing' => ['label' => ' ', 'entries' => [60]]];
        Functions\when('get_permalink')->alias(fn (int $id): string => $id === 20 ? $this->home . '/' : $this->home . '/?p=' . $id);

        self::assertSame([
            ['url' => 'https://gooddeal.example/', 'origin' => 'EXTENSION', 'pageType' => 'Home page'],
            ['url' => 'https://gooddeal.example/?p=60', 'origin' => 'EXTENSION'],
        ], self::json((new SitePages(self::HOME, false))->proposed()));
    }

    #[Test]
    #[TestDox('the templates of a page builder, that neither the menus nor the search of the site offer, are no page of it; what one of the two offers is')]
    public function templates(): void
    {
        // As Elementor and WP Job Manager declare them, and a type of pages kept out of the search.
        $this->postTypes = [
            'elementor_library' => ['label' => 'Template', 'entries' => [70], 'inMenus' => false, 'searched' => false],
            'e-floating-buttons' => ['label' => 'Floating Element', 'entries' => [75], 'inMenus' => false],
            'job_listing' => ['label' => 'Job', 'entries' => [80], 'inMenus' => false],
            'landing' => ['label' => 'Landing page', 'entries' => [90], 'searched' => false],
        ];

        self::assertSame(
            [self::HOME, 'https://gooddeal.example/?p=80', 'https://gooddeal.example/?p=90'],
            array_column(self::json((new SitePages(self::HOME, false))->proposed()), 'url'),
        );
    }

    #[Test]
    #[TestDox('a page that a plugin makes a link to another site, or leaves without an address, is not proposed: the latest one that is of this site is')]
    public function linksElsewhere(): void
    {
        $this->options = ['page_for_posts' => 3, 'show_on_front' => 'page'];
        $this->postTypes = [
            'page' => ['label' => 'Page', 'entries' => [25, 24, 23, 22, 21]],
            'event' => ['label' => 'Event', 'entries' => [50]],
            'testimonial' => ['label' => 'Testimonial', 'entries' => [60]],
        ];
        $this->links = [
            3 => 'https://blog.example/',
            25 => '',
            24 => 'https://hotel.example/our-rooms',
            23 => 'https://hotel.example/book',
            22 => 'http://GoodDeal.example/contact',
            50 => 'https://tickets.example/summer',
            60 => '',
        ];

        self::assertSame(
            [self::HOME, 'http://GoodDeal.example/contact'],
            array_column(self::json((new SitePages(self::HOME, false))->proposed()), 'url'),
        );
    }

    #[Test]
    #[TestDox('an entry or a term that WordPress gives no address for is no page: the others are proposed')]
    public function noAddress(): void
    {
        $this->options = ['page_for_posts' => 3, 'show_on_front' => 'page'];
        $this->postTypes = ['post' => ['label' => 'Post', 'entries' => [13, 12]], 'event' => ['label' => 'Event', 'entries' => [50]]];
        $this->taxonomies = ['category' => ['label' => 'Category', 'terms' => [4]]];
        Functions\when('get_permalink')->alias(fn (int $id): string|false => $id === 12 ? $this->home . '/?p=12' : false);
        Functions\when('get_term_link')->justReturn(new \WP_Error('invalid_term', 'Empty Term.'));

        self::assertSame(
            [self::HOME, 'https://gooddeal.example/?p=12'],
            array_column(self::json((new SitePages(self::HOME, false))->proposed()), 'url'),
        );
    }
}
