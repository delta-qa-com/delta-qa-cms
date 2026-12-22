<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress\Tests\Support;

use Brain\Monkey\Functions;
use DeltaQa\Cms\Core\Tests\Support\DeltaQaInMemory;
use DeltaQa\WordPress\AdminPage;
use DeltaQa\WordPress\PageScript;

/**
 * The plugin on GoodDeal, loaded by its main file as WordPress does, talking to a Delta-QA in memory: a test does what a
 * person, WordPress or WP-Cron does, and reads what the admin shows and what Delta-QA received.
 */
abstract class PluginTestCase extends WordPressTestCase
{
    protected const PLUGIN = __DIR__ . '/../../delta-qa.php';

    protected const APP = DeltaQaInMemory::APP;

    protected const PAGE = 'https://gooddeal.example/wp-admin/admin.php?page=delta-qa';

    protected const CAMPAIGN = 'utm_source=wordpress&utm_medium=plugin&utm_campaign=wordpress&utm_content=';

    protected const WOOCOMMERCE = 'woocommerce/woocommerce.php';

    protected const YOAST = 'wordpress-seo/wp-seo.php';

    protected const HELLO = 'hello.php';

    protected DeltaQaInMemory $deltaQa;

    /** The screen of the admin the person is on. */
    protected ?string $screen = 'dashboard';

    protected function setUp(): void
    {
        parent::setUp();
        $this->deltaQa = new DeltaQaInMemory(static fn (): \DateTimeImmutable => new \DateTimeImmutable('@' . Time::now()));
        $this->network();
        $this->answers();
        $this->plugins = [
            self::WOOCOMMERCE => ['Name' => 'WooCommerce', 'Version' => '9.4'],
            self::YOAST => ['Name' => 'Yoast SEO', 'Version' => '24.0'],
            self::HELLO => ['Name' => 'Hello Dolly', 'Version' => '1.7.2'],
        ];
        $this->options['active_plugins'] = [self::WOOCOMMERCE, self::YOAST];
        $this->updateTheme('storefront', 'Storefront', '4.6');
        $this->updateTheme('storefront-child', 'GoodDeal &amp; Co', '1.0');
        $this->postTypes = ['post' => ['label' => 'Post', 'entries' => [12]]];
        $this->request();
    }

    protected function tearDown(): void
    {
        $_GET = $_POST = [];
        parent::tearDown();
    }

    /** A request reaches WordPress: it loads the plugin. */
    protected function request(): void
    {
        $this->forgetTheRequest();
        require self::PLUGIN;
        $this->happens('init');
    }

    /** The other request is one of the admin, and loads the plugin too. */
    protected function meanwhile(\Closure $does): void
    {
        parent::meanwhile(function () use ($does): void {
            [$before, $this->inTheAdmin] = [$this->inTheAdmin, true];
            $this->request();
            $does();
            $this->inTheAdmin = $before;
        });
    }

    /** WP-Cron runs in a request of its own, outside the admin. */
    protected function cron(int $ahead = 0): void
    {
        [$before, $this->inTheAdmin] = [$this->inTheAdmin, false];
        $this->request();
        parent::cron($ahead);
        $this->inTheAdmin = $before;
        $this->request();
    }

    /** A person deletes the plugin: WordPress runs its `uninstall.php`. */
    protected function deletesThePlugin(): void
    {
        $this->keepTheLog();
        if (!defined('WP_UNINSTALL_PLUGIN')) {
            define('WP_UNINSTALL_PLUGIN', 'delta-qa/delta-qa.php');
        }
        require __DIR__ . '/../../uninstall.php';
    }

    /**
     * An action of the admin that ends the request.
     *
     * @param array<string, mixed> $get
     * @param array<string, mixed> $post
     */
    protected function ends(string $hook, array $get = [], array $post = []): Sent
    {
        [$_GET, $_POST] = [$get, $post];
        try {
            $this->happens($hook);
        } catch (Sent $sent) {
            return $sent;
        } finally {
            $_GET = $_POST = [];
        }
        self::fail('The request did not end');
    }

    /**
     * A person chooses « Connect to Delta-QA », and agrees in the window that opens.
     */
    protected function connect(): Sent
    {
        return $this->comesBack($this->deltaQa->agrees($this->ends('admin_post_' . AdminPage::CONNECT_ACTION)->text()));
    }

    /**
     * The window comes back to the page of the plugin.
     *
     * @param array<string, string> $query
     */
    protected function comesBack(array $query): Sent
    {
        return $this->ends('admin_init', ['page' => AdminPage::SLUG] + $query);
    }

    /**
     * The site is connected and its first check is over, nothing to review: the calls that led there are forgotten.
     */
    protected function connected(): void
    {
        $this->connect();
        $this->deltaQa->checkFinishes();
        $this->state();
        $this->deltaQa->calls = [];
        self::assertSame([], $this->logged());
    }

    /** The next request finds a site no one has connected yet. */
    protected function isNotConnected(): void
    {
        $this->options = array_filter($this->options, static fn (string $name): bool => !str_starts_with($name, 'delta_qa_'), ARRAY_FILTER_USE_KEY);
        $this->request();
    }

    /**
     * An update ends, whatever made it: WordPress says so.
     *
     * @param array<string, mixed> $what what WordPress says of it
     */
    protected function updated(array $what): void
    {
        $this->happens('upgrader_process_complete', new \stdClass(), $what);
    }

    /**
     * Two minutes after the last update, WP-Cron tells it.
     */
    protected function told(): void
    {
        $this->cron(120);
    }

    /**
     * What a person made, or WordPress, in an earlier request: the new version of a plugin.
     */
    protected function pluginUpdated(string $plugin, string $version): void
    {
        $this->updatePlugin($plugin, $version);
        $this->updated(['action' => 'update', 'type' => 'plugin', 'plugins' => [$plugin]]);
    }

    /** A page of the admin opens, two minutes at least after the site was read last; WP-Cron then reads it. */
    protected function siteIsReadAgain(): void
    {
        $this->timePasses(121);
        $this->request();
        $this->cron();
    }

    /**
     * @return list<string> what Delta-QA was told: its calls, without those that only read
     */
    protected function sent(): array
    {
        return array_values(array_filter($this->deltaQa->calls, static fn (string $call): bool => !str_starts_with($call, 'GET ')));
    }

    protected function timePasses(int $seconds): void
    {
        Time::passes($seconds);
    }

    /**
     * @return string the page of the plugin
     */
    protected function page(): string
    {
        return $this->menu()['page'];
    }

    /**
     * @return string what the menu of the admin says of the plugin
     */
    protected function menuTitle(): string
    {
        return $this->menu()['title'];
    }

    /**
     * @return array<array-key, mixed> what the page of the plugin learns once it is shown
     *
     * @phpstan-impure
     */
    protected function state(): array
    {
        $answer = $this->ends('wp_ajax_' . PageScript::STATUS_ACTION)->json();
        self::assertIsArray($answer['data']);

        return $answer['data'];
    }

    /**
     * @return array{status: int, type: string, cache: string, body: string}
     */
    protected function photo(): array
    {
        $attached = $this->hooks['wp_ajax_' . PageScript::PHOTO_ACTION][0]['callback'] ?? null;
        self::assertIsArray($attached);
        self::assertInstanceOf(PageScript::class, $attached[0]);

        return $attached[0]->photoAnswer();
    }

    /**
     * @return array{title: string, page: string}
     */
    private function menu(): array
    {
        $menu = null;
        Functions\when('add_menu_page')->alias(static function (string $page, string $title, string $capability, string $slug, callable $render) use (&$menu): string {
            self::assertSame(['manage_options', AdminPage::SLUG], [$capability, $slug]);
            ob_start();
            $render();
            $menu = ['title' => $title, 'page' => (string) ob_get_clean()];

            return 'toplevel_page_' . $slug;
        });
        $this->happens('admin_menu');
        self::assertNotNull($menu, 'The plugin has no page');

        return $menu;
    }

    private function network(): void
    {
        Functions\when('wp_remote_request')->alias(function (string $url, array $args): array|\WP_Error {
            $headers = $args['headers'];
            $body = $args['body'] ?? null;
            self::assertIsString($args['method']);
            self::assertIsArray($headers);
            self::assertTrue($body === null || is_string($body));

            return $this->deltaQa->answer($args['method'], $url, $headers, $body) ?? new \WP_Error('http_request_failed', 'cURL error 28: timed out');
        });
        Functions\when('is_wp_error')->alias(static fn (mixed $thing): bool => $thing instanceof \WP_Error);
        Functions\when('wp_remote_retrieve_response_code')->alias(static fn (array $answer): mixed => $answer['status']);
        Functions\when('wp_remote_retrieve_headers')->alias(static fn (array $answer): mixed => $answer['headers']);
        Functions\when('wp_remote_retrieve_body')->alias(static fn (array $answer): mixed => $answer['body']);
    }

    private function answers(): void
    {
        Functions\when('plugin_basename')->justReturn('delta-qa/delta-qa.php');
        Functions\when('load_plugin_textdomain')->justReturn(true);
        Functions\when('get_current_screen')->alias(fn (): ?object => $this->screen === null ? null : (object) ['id' => $this->screen]);
        Functions\when('wp_safe_redirect')->alias(function (string $location): never {
            $allowed = [parse_url($this->home, PHP_URL_HOST)];
            foreach ($this->hooks['allowed_redirect_hosts'] ?? [] as $filter) {
                $allowed = ($filter['callback'])($allowed);
            }
            self::assertIsArray($allowed);
            self::assertContains(parse_url($location, PHP_URL_HOST), $allowed, 'WordPress sends the browser only to a host it was told');

            throw new Sent(302, $location);
        });
        Functions\when('wp_die')->alias(static function (string $sentence, int $status): never {
            throw new Sent($status, $sentence);
        });
        Functions\when('wp_send_json_success')->alias(static function (mixed $data): never {
            throw new Sent(200, ['success' => true, 'data' => $data]);
        });
        Functions\when('wp_send_json_error')->alias(static function (mixed $data, int $status = 200): never {
            throw new Sent($status, ['success' => false, 'data' => $data]);
        });
    }
}
