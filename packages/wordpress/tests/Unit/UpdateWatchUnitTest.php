<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress\Tests\Unit;

use Brain\Monkey\Functions;
use DeltaQa\WordPress\Linking;
use DeltaQa\WordPress\OptionConnectionStore;
use DeltaQa\WordPress\Tests\Support\FakeTransport;
use DeltaQa\WordPress\Tests\Support\WordPressTestCase;
use DeltaQa\WordPress\UpdateDelivery;
use DeltaQa\WordPress\UpdateWatch;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Endpoint;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * What the plugin notices of an update — in the admin, several at once, or by WordPress itself — and what it plans
 * to say: never a call while the update runs.
 */
final class UpdateWatchUnitTest extends WordPressTestCase
{
    private const APP = 'https://app.delta-qa.test';

    /** @var array<string, array{Name: string, Version: string}> the plugins on disk, by file */
    private array $plugins = [
        'woocommerce/woocommerce.php' => ['Name' => 'WooCommerce', 'Version' => '9.5'],
        'wordpress-seo/wp-seo.php' => ['Name' => 'Yoast SEO', 'Version' => '24.0'],
    ];

    /** @var array<string, array{Name: string, Version: string}> the themes on disk, by slug */
    private array $themes = ['twentytwentyfive' => ['Name' => 'Twenty Twenty-Five', 'Version' => '1.0']];

    private FakeTransport $delta;

    private UpdateWatch $watch;

    protected function setUp(): void
    {
        parent::setUp();
        Functions\when('get_plugin_data')->alias(function (string $file): array {
            $name = substr($file, strlen(WP_PLUGIN_DIR . '/'));
            self::assertArrayHasKey($name, $this->plugins);

            return $this->plugins[$name];
        });
        Functions\when('wp_get_theme')->alias(fn (string $slug): object => new class ($this->themes[$slug]) {
            /** @param array{Name: string, Version: string} $header */
            public function __construct(private readonly array $header)
            {
            }

            public function get(string $field): string
            {
                return $this->header[$field] ?? '';
            }
        });
        $this->options[Linking::SITE_OPTION] = ['id' => 'site-1', 'url' => 'https://shop.example/', 'api' => self::APP . '/api/cms/v1'];
        $this->delta = new FakeTransport();
        $linking = new Linking(Endpoint::forApp(self::APP), $this->delta, new OptionConnectionStore());
        $this->watch = new UpdateWatch(new UpdateDelivery($linking, $this->errorLog()));
    }

    private static function inTheAdmin(): object
    {
        return (object) ['skin' => new \stdClass()];
    }

    private static function byWordPress(): object
    {
        return (object) ['skin' => new \Automatic_Upgrader_Skin()];
    }

    /**
     * @return list<array<array-key, mixed>> the updates planned, in order
     */
    private function planned(): array
    {
        return array_map(static function (array $event): array {
            self::assertSame(UpdateDelivery::HOOK, $event['hook']);
            self::assertSame(1, $event['args'][1]);
            $update = $event['args'][0];
            self::assertIsArray($update);

            return $update;
        }, $this->events);
    }

    private function update(string $plugin, string $to): void
    {
        $this->watch->noteBefore(true, ['plugin' => $plugin]);
        $this->plugins[$plugin]['Version'] = $to;
    }

    #[Test]
    #[TestDox('plugins updated at once in the admin: one call planned, naming each, not automatic — and nothing sent while the update runs')]
    public function bulkInTheAdmin(): void
    {
        $this->update('woocommerce/woocommerce.php', '9.5.1');
        $this->update('wordpress-seo/wp-seo.php', '24.1');

        $this->watch->updatedInTheAdmin(self::inTheAdmin(), [
            'action' => 'update', 'type' => 'plugin', 'bulk' => true,
            'plugins' => ['woocommerce/woocommerce.php', 'wordpress-seo/wp-seo.php'],
        ]);

        self::assertSame([[
            'kind' => 'EXTENSION',
            'automatic' => false,
            'items' => [
                ['name' => 'WooCommerce', 'from' => '9.5', 'to' => '9.5.1'],
                ['name' => 'Yoast SEO', 'from' => '24.0', 'to' => '24.1'],
            ],
        ]], $this->planned());
        self::assertSame([], $this->delta->requests);
    }

    #[Test]
    #[TestDox('updates WordPress made by itself: said once, as automatic, by the end of its run; a failed one is not said')]
    public function byWordPressItself(): void
    {
        $this->update('woocommerce/woocommerce.php', '9.5.1');
        $this->watch->noteBefore(true, ['plugin' => 'wordpress-seo/wp-seo.php']);
        $this->watch->noteCoreAfter('6.9.1');

        $this->watch->updatedInTheAdmin(self::byWordPress(), ['action' => 'update', 'type' => 'plugin', 'plugin' => 'woocommerce/woocommerce.php']);
        $this->watch->updatedInTheAdmin(self::byWordPress(), ['action' => 'update', 'type' => 'core']);
        self::assertSame([], $this->planned());

        $this->watch->updatedByWordPress([
            'core' => [(object) ['item' => (object) ['version' => '6.9.1'], 'result' => '6.9.1']],
            'plugin' => [
                (object) ['item' => (object) ['plugin' => 'woocommerce/woocommerce.php'], 'result' => true],
                (object) ['item' => (object) ['plugin' => 'wordpress-seo/wp-seo.php'], 'result' => new \WP_Error('download_failed')],
            ],
            'translation' => [(object) ['item' => (object) ['language' => 'fr_FR'], 'result' => true]],
        ]);

        self::assertSame([
            ['kind' => 'CORE', 'automatic' => true, 'items' => [['name' => 'WordPress', 'from' => '6.9', 'to' => '6.9.1']]],
            ['kind' => 'EXTENSION', 'automatic' => true, 'items' => [['name' => 'WooCommerce', 'from' => '9.5', 'to' => '9.5.1']]],
        ], $this->planned());
    }

    #[Test]
    #[TestDox('WordPress updated in the admin: its version before is the one that runs the request, its version after the one installed')]
    public function coreInTheAdmin(): void
    {
        $this->watch->noteCoreAfter('6.9.1');

        $this->watch->updatedInTheAdmin(self::inTheAdmin(), ['action' => 'update', 'type' => 'core']);

        self::assertSame([['kind' => 'CORE', 'automatic' => false, 'items' => [['name' => 'WordPress', 'from' => '6.9', 'to' => '6.9.1']]]], $this->planned());
    }

    #[Test]
    #[TestDox('the theme updated in the admin is said by its name, from its version to the next')]
    public function theme(): void
    {
        $this->watch->noteBefore(true, ['theme' => 'twentytwentyfive']);
        $this->themes['twentytwentyfive']['Version'] = '1.1';

        $this->watch->updatedInTheAdmin(self::inTheAdmin(), ['action' => 'update', 'type' => 'theme', 'themes' => ['twentytwentyfive']]);

        self::assertSame([['kind' => 'THEME', 'automatic' => false, 'items' => [['name' => 'Twenty Twenty-Five', 'from' => '1.0', 'to' => '1.1']]]], $this->planned());
    }

    #[Test]
    #[TestDox('the name of a theme is said as its author wrote it, never as WordPress escapes it for HTML')]
    public function themeNamedInPlainText(): void
    {
        // WP_Theme::get() passes the name through wp_kses(): « & » comes back as « &amp; ».
        $this->themes['twentytwentyfive'] = ['Name' => 'Ink &amp; Paper <em>Pro</em>', 'Version' => '1.0'];
        $this->watch->noteBefore(true, ['theme' => 'twentytwentyfive']);
        $this->themes['twentytwentyfive']['Version'] = '1.1';

        $this->watch->updatedInTheAdmin(self::inTheAdmin(), ['action' => 'update', 'type' => 'theme', 'themes' => ['twentytwentyfive']]);

        self::assertSame([['kind' => 'THEME', 'automatic' => false, 'items' => [['name' => 'Ink & Paper Pro', 'from' => '1.0', 'to' => '1.1']]]], $this->planned());
    }

    #[Test]
    #[TestDox('an install, a translation, a package whose version did not move, or a site not linked: nothing is planned')]
    public function nothingMoved(): void
    {
        $this->watch->noteBefore(true, ['plugin' => 'woocommerce/woocommerce.php']);
        $this->watch->updatedInTheAdmin(self::inTheAdmin(), ['action' => 'install', 'type' => 'plugin']);
        $this->watch->updatedInTheAdmin(self::inTheAdmin(), ['action' => 'update', 'type' => 'translation']);
        $this->watch->updatedInTheAdmin(self::inTheAdmin(), ['action' => 'update', 'type' => 'plugin', 'plugin' => 'woocommerce/woocommerce.php']);
        unset($this->options[Linking::SITE_OPTION]);
        $this->update('wordpress-seo/wp-seo.php', '24.1');
        $this->watch->updatedInTheAdmin(self::inTheAdmin(), ['action' => 'update', 'type' => 'plugin', 'plugin' => 'wordpress-seo/wp-seo.php']);

        self::assertSame([], $this->events);
    }

    #[Test]
    #[TestDox('a plugin updated whose version before was not noted is said, on the page of the plugin and in the error log — never planned with a guessed version')]
    public function versionBeforeUnknown(): void
    {
        $this->watch->updatedInTheAdmin(self::inTheAdmin(), ['action' => 'update', 'type' => 'plugin', 'plugin' => 'woocommerce/woocommerce.php']);

        self::assertSame([], $this->events);
        self::assertIsString($this->options[UpdateDelivery::FAILURE_OPTION] ?? null);
        self::assertStringContainsString('WooCommerce → 9.5', $this->options[UpdateDelivery::FAILURE_OPTION]);
        self::assertCount(1, $this->logged);
    }
}
