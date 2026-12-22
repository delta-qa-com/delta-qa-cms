<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress;

use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Model\PageOrigin;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Model\PageRequest;

/**
 * The pages the plugin proposes for this site: one page of each type it publishes, each named by its true type
 * (« Plain page », not « Page »).
 *
 * In this order: the home page; the page of the posts, when a static page is the home page; for each public type
 * of content, its latest published entry, open to all; for each public taxonomy, its term with the most entries;
 * with WooCommerce, the shop and the cart. The special pages — home, posts, the pages of WooCommerce — are never
 * proposed as a plain page. An address proposed twice is proposed once, under its first type. An entry whose address a
 * plugin makes a link to another site, or removes, is no page of this one.
 */
final class SitePages
{
    /**
     * The types whose entries have an address no visitor opens: the media files, and the floating buttons of Elementor,
     * drawn over the pages of the site.
     */
    private const NOT_PAGES = ['attachment', 'e-floating-buttons'];

    /** The taxonomy of the formats of posts: not a page a visitor opens. */
    private const POST_FORMAT = 'post_format';

    /** How many entries of a type are read to find one that is a page of this site. */
    private const CANDIDATES = 10;

    /**
     * @param string $home        the address of the home page
     * @param bool   $woocommerce whether WooCommerce runs on the site
     */
    public function __construct(
        private readonly string $home,
        private readonly bool $woocommerce,
    ) {
    }

    public static function ofThisSite(string $home): self
    {
        return new self($home, function_exists('WC'));
    }

    /**
     * @return list<PageRequest> the pages, proposed by the plugin
     */
    public function proposed(): array
    {
        /** @var array<string, PageRequest> $pages by address */
        $pages = [];
        $this->propose($pages, $this->home, __('Home page', 'delta-qa'));
        $postsPage = $this->postsPage();
        if ($postsPage !== null) {
            $this->propose($pages, get_permalink($postsPage), __('Blog page', 'delta-qa'));
        }
        $special = $this->specialPages();
        foreach (get_post_types(['public' => true], 'objects') as $type) {
            // The templates of a page builder are public too, and show the home page to a visitor: neither the menus of the
            // site offer them, nor its search.
            $isTemplate = !$type->show_in_nav_menus && $type->exclude_from_search;
            if (in_array($type->name, self::NOT_PAGES, true) || $isTemplate || !is_post_type_viewable($type->name)) {
                continue;
            }
            $this->propose($pages, $this->latest($type->name, $special), self::typeOfEntry($type->name, self::singular($type->labels)));
        }
        foreach (get_taxonomies(['public' => true], 'objects') as $taxonomy) {
            if ($taxonomy->name === self::POST_FORMAT || !is_taxonomy_viewable($taxonomy->name)) {
                continue;
            }
            $term = self::mostUsedTerm($taxonomy->name);
            if ($term !== null) {
                $this->propose($pages, get_term_link($term, $taxonomy->name), self::named(self::singular($taxonomy->labels)));
            }
        }
        if ($this->woocommerce) {
            foreach (['shop' => __('Shop', 'delta-qa'), 'cart' => __('Cart', 'delta-qa')] as $page => $type) {
                $id = $this->wooPage($page);
                if ($id !== null) {
                    $this->propose($pages, get_permalink($id), $type);
                }
            }
        }

        return array_values($pages);
    }

    /**
     * @param array<string, PageRequest> $pages
     * @param mixed                      $url   the address WordPress gives, as {@see isOfThisSite()} takes it
     */
    private function propose(array &$pages, mixed $url, ?string $type): void
    {
        if ($this->isOfThisSite($url) && !isset($pages[$url])) {
            $pages[$url] = new PageRequest($url, $type, PageOrigin::Extension);
        }
    }

    /**
     * @param mixed $url the address WordPress gives an entry or a term, that any plugin may have changed or removed
     *
     * @phpstan-assert-if-true string $url
     */
    private function isOfThisSite(mixed $url): bool
    {
        $host = is_string($url) ? wp_parse_url($url, PHP_URL_HOST) : null;
        $home = wp_parse_url($this->home, PHP_URL_HOST);

        return is_string($host) && is_string($home) && strcasecmp($host, $home) === 0;
    }

    /**
     * The true type of an entry: WordPress says « Page » for any page, the home page, the blog page and the shop included: the plugin names those by their own type.
     */
    private static function typeOfEntry(string $postType, string $label): ?string
    {
        return match ($postType) {
            'post' => __('Blog post', 'delta-qa'),
            'page' => __('Page', 'delta-qa'),
            'product' => __('Product page', 'delta-qa'),
            default => self::named($label),
        };
    }

    /**
     * @return string the singular name of a type of content or of a taxonomy, as WordPress translates it
     */
    private static function singular(object $labels): string
    {
        $name = $labels->singular_name ?? '';

        return is_string($name) ? $name : '';
    }

    /**
     * @return string|null the label, or null when the type has none: Delta-QA then names the page by its path
     */
    private static function named(string $label): ?string
    {
        $label = PlainText::of($label);

        return $label === '' ? null : $label;
    }

    private function postsPage(): ?int
    {
        $id = self::pageOption('page_for_posts');

        return get_option('show_on_front') === 'page' && $id > 0 && get_post_status($id) === 'publish' ? $id : null;
    }

    /**
     * @return list<int> the pages that are never proposed as a plain page
     */
    private function specialPages(): array
    {
        $special = [self::pageOption('page_on_front'), self::pageOption('page_for_posts')];
        if ($this->woocommerce) {
            foreach (['shop', 'cart', 'checkout', 'myaccount'] as $page) {
                $special[] = wc_get_page_id($page);
            }
        }

        return array_values(array_filter($special, static fn (int $id): bool => $id > 0));
    }

    /**
     * @return int the page an option of WordPress names, 0 for none
     */
    private static function pageOption(string $option): int
    {
        $id = get_option($option, 0);

        return is_numeric($id) ? (int) $id : 0;
    }

    private function wooPage(string $page): ?int
    {
        $id = wc_get_page_id($page);

        return $id > 0 && get_post_status($id) === 'publish' ? $id : null;
    }

    /**
     * @param list<int> $special
     *
     * @return string|null the address of the latest entry of this type, null when none is a page of this site of its own
     */
    private function latest(string $postType, array $special): ?string
    {
        $ids = get_posts([
            'post_type' => $postType,
            'post_status' => 'publish',
            'has_password' => false,
            'numberposts' => count($special) + self::CANDIDATES,
            'orderby' => 'date',
            'order' => 'DESC',
            'fields' => 'ids',
        ]);
        foreach (array_diff(array_map('intval', $ids), $special) as $id) {
            $url = get_permalink($id);
            if ($this->isOfThisSite($url)) {
                return $url;
            }
        }

        return null;
    }

    private static function mostUsedTerm(string $taxonomy): ?int
    {
        $ids = get_terms([
            'taxonomy' => $taxonomy,
            'hide_empty' => true,
            'number' => 1,
            'orderby' => 'count',
            'order' => 'DESC',
            'fields' => 'ids',
        ]);
        if ($ids instanceof \WP_Error) {
            throw new \UnexpectedValueException(esc_html('The terms of the taxonomy ' . $taxonomy . ' cannot be read: ' . $ids->get_error_code()));
        }
        $id = reset($ids);

        return $id === false ? null : (int) $id;
    }
}
