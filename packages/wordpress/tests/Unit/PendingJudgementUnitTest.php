<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress\Tests\Unit;

use Brain\Monkey\Functions;
use DeltaQa\WordPress\Tests\Support\PluginTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * What every page of the admin says while the last check of the site waits for a judgement: the notice, the « 1 » of
 * the black bar and of the menu.
 */
final class PendingJudgementUnitTest extends PluginTestCase
{
    private const READ = 'delta_qa_read_site';

    private const HELLO_AND_OTHERS = ['p1.php' => '1.1', 'p2.php' => '1.1', 'p3.php' => '1.1', 'p4.php' => '1.1', 'p5.php' => '1.1', 'p6.php' => '1.1'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->connected();
    }

    /**
     * A check that these updates launched ends, and WP-Cron reads it.
     *
     * @param array<string, string> $updates the new versions, by the file of the plugin
     */
    private function checked(int $pendingPages, array $updates = []): void
    {
        foreach ($updates as $plugin => $version) {
            $this->updatePlugin($plugin, $version);
        }
        if ($updates === []) {
            $this->ends('admin_post_delta_qa_verify_now');
        } else {
            $this->updated(['action' => 'update', 'type' => 'plugin']);
            $this->told();
        }
        $this->deltaQa->checkFinishes($pendingPages);
        $this->siteIsReadAgain();
    }

    /** A page of the admin opens, two minutes after the last read at least. */
    private function adminPageOpens(): void
    {
        unset($this->transients['delta_qa_fresh']);
        $this->request();
    }

    /**
     * @phpstan-impure
     */
    private function notices(): string
    {
        return $this->printed('admin_notices');
    }

    private function blackBar(): string
    {
        $bar = new \WP_Admin_Bar();
        $this->happens('admin_bar_menu', $bar);
        $title = $bar->nodes['delta-qa']['title'] ?? '';
        self::assertIsString($title);

        return $title;
    }

    /**
     * @return list<string> the styles the plugin adds to those of the black bar
     */
    private function barStyles(bool $barShows): array
    {
        $styles = [];
        Functions\when('is_admin_bar_showing')->justReturn($barShows);
        Functions\when('wp_add_inline_style')->alias(static function (string $handle, string $css) use (&$styles): bool {
            self::assertSame('admin-bar', $handle);
            $styles[] = $css;

            return true;
        });
        $this->happens('admin_enqueue_scripts', 'index.php');

        return $styles;
    }

    #[Test]
    #[TestDox('no page of the admin calls Delta-QA: it plans one read by WP-Cron, once every two minutes')]
    public function neverBlocking(): void
    {
        $this->events = [];
        $this->adminPageOpens();
        $this->request();

        self::assertSame([], $this->deltaQa->calls);
        self::assertSame([self::READ], array_column($this->events, 'hook'));
        self::assertSame(0, $this->plannedIn(self::READ), 'WP-Cron runs it once this very page is sent');
        $this->cron();
        self::assertSame(['GET site'], $this->deltaQa->calls);
        self::assertSame([], $this->events, 'read a moment ago');
    }

    #[Test]
    #[TestDox('what every page of the admin reads comes with the options WordPress loads anyway; the rest is loaded when it is needed')]
    public function options(): void
    {
        $this->checked(1, [self::WOOCOMMERCE => '9.5']);

        $kept = array_intersect_key($this->autoloaded, $this->options);
        self::assertEqualsCanonicalizing(['delta_qa_site', 'delta_qa_judgement'], array_keys($kept, true, true));
        self::assertEqualsCanonicalizing(['delta_qa_connection', 'delta_qa_declared', 'delta_qa_told'], array_keys($kept, false, true));
    }

    #[Test]
    #[TestDox('what a script asks, the page of the plugin — which reads the site itself —, someone who cannot judge, a visitor: no read is planned')]
    public function noReadPlanned(): void
    {
        $this->events = [];

        Functions\when('wp_doing_ajax')->justReturn(true);
        $this->adminPageOpens();
        Functions\when('wp_doing_ajax')->justReturn(false);

        $_GET = ['page' => 'delta-qa'];
        $this->adminPageOpens();
        $_GET = [];

        $this->canManage = false;
        $this->adminPageOpens();
        $this->canManage = true;

        $this->inTheAdmin = false;
        $this->adminPageOpens();

        self::assertSame([], $this->events);
    }

    #[Test]
    #[TestDox('a page changed after an update: the notice names it and links to the check; « 1 » on the black bar and on the menu')]
    public function onePageChanged(): void
    {
        $this->checked(1, [self::WOOCOMMERCE => '9.5']);

        self::assertMatchesRegularExpression(
            '~^<div class="notice notice-warning"><p>Delta-QA: a page changed after WooCommerce 9\.5\. Review the change: an enhancement, or a regression\?'
            . ' <a href="' . self::APP . '/comparisons/[\w-]+\?' . self::CAMPAIGN . 'notice" target="_blank" rel="noopener">Review the changes</a></p></div>$~',
            $this->notices(),
        );
        $spoken = '<span class="screen-reader-text">A check is waiting for your review.</span>';
        self::assertSame('Delta-QA <span class="ab-label awaiting-mod pending-count count-1" aria-hidden="true">1</span>' . $spoken, $this->blackBar());
        self::assertSame('Delta-QA <span class="awaiting-mod count-1"><span class="pending-count" aria-hidden="true">1</span>' . $spoken . '</span>', $this->menuTitle());
    }

    #[Test]
    #[TestDox('the admin of a network says it as well; the page of the plugin, which says it itself, does not say it twice')]
    public function whereItShows(): void
    {
        $this->checked(1, [self::WOOCOMMERCE => '9.5']);
        self::assertSame($this->notices(), $this->printed('network_admin_notices'));

        $_GET = ['page' => 'delta-qa'];

        self::assertSame('', $this->notices());
    }

    #[Test]
    #[TestDox('another update before the first one is judged: both are named, for either may be the one that changed the page')]
    public function severalChecks(): void
    {
        $this->checked(1, [self::WOOCOMMERCE => '9.5']);
        $this->checked(1, [self::YOAST => '24.1']);

        self::assertStringContainsString('<p>Delta-QA: a page changed after WooCommerce 9.5, Yoast SEO 24.1. ', $this->notices());
    }

    /**
     * @return iterable<string, array{int, array<string, string>, string}>
     */
    public static function sentences(): iterable
    {
        yield 'several pages, several updates' => [3, [self::WOOCOMMERCE => '9.5', self::YOAST => '24.1'], 'Delta-QA: 3 pages changed after WooCommerce 9.5, Yoast SEO 24.1. '];
        yield 'more updates than a sentence names' => [1, self::HELLO_AND_OTHERS, 'Delta-QA: a page changed after Plugin 1 1.1, Plugin 2 1.1, Plugin 3 1.1, Plugin 4 1.1, Plugin 5 1.1 and others. '];
        yield 'one page, « Check now »' => [1, [], 'Delta-QA: a page changed at the latest check. '];
        yield 'several pages, « Check now »' => [2, [], 'Delta-QA: 2 pages changed at the latest check. '];
    }

    /**
     * @param array<string, string> $updates
     */
    #[Test]
    #[DataProvider('sentences')]
    #[TestDox('$sentence')]
    public function sentence(int $pages, array $updates, string $sentence): void
    {
        foreach (array_keys(self::HELLO_AND_OTHERS) as $rank => $plugin) {
            $this->plugins[$plugin] = ['Name' => 'Plugin ' . ($rank + 1), 'Version' => '1.0'];
        }
        $this->options['active_plugins'] = array_keys($this->plugins);
        $this->happens('activated_plugin');
        $this->told();

        $this->checked($pages, $updates);

        self::assertStringContainsString('<p>' . $sentence . 'Review the change: an enhancement, or a regression?', $this->notices());
    }

    #[Test]
    #[TestDox('the « 1 » of the black bar is in the colour of the scheme of the person, else in the red of WordPress')]
    public function badge(): void
    {
        self::assertSame([], $this->barStyles(true));

        $this->checked(1);

        self::assertSame([], $this->barStyles(false));
        $styles = $this->barStyles(true);
        self::assertCount(1, $styles);
        self::assertStringContainsString('#wpadminbar #wp-toolbar #wp-admin-bar-delta-qa span.awaiting-mod{', $styles[0]);
        self::assertStringContainsString('background:var(--wp-admin-theme-color,#d63638);color:#fff', $styles[0]);
    }

    #[Test]
    #[TestDox('nothing to judge: the black bar and the menu name the plugin alone, and there is no notice')]
    public function nothingToJudge(): void
    {
        $this->checked(0, [self::WOOCOMMERCE => '9.5']);

        self::assertSame(['', 'Delta-QA', 'Delta-QA'], [$this->notices(), $this->blackBar(), $this->menuTitle()]);
    }

    #[Test]
    #[TestDox('judged in Delta-QA: the notice and the « 1 » leave once the site is read again')]
    public function judged(): void
    {
        $this->checked(1);
        $this->deltaQa->everyPageIsJudged();
        self::assertNotSame('', $this->notices());

        $this->siteIsReadAgain();

        self::assertSame(['', 'Delta-QA', 'Delta-QA'], [$this->notices(), $this->blackBar(), $this->menuTitle()]);
    }

    #[Test]
    #[TestDox('Delta-QA out of reach: the log says it, and the admin keeps saying what was read last')]
    public function outOfReach(): void
    {
        $this->checked(1);
        $this->deltaQa->cut('GET site');
        $this->siteIsReadAgain();

        self::assertNotSame('', $this->notices());
        self::assertCount(1, $this->logged());
    }

    #[Test]
    #[TestDox('the site removed in Delta-QA: nothing asks for a judgement any more')]
    public function linkLost(): void
    {
        $this->checked(1);
        $this->deltaQa->removeSite();
        $this->siteIsReadAgain();

        self::assertStringNotContainsString('a page changed', $this->notices());
        self::assertSame(['', 'Delta-QA'], [$this->blackBar(), $this->menuTitle()]);
    }

    #[Test]
    #[TestDox('someone who cannot judge sees neither notice nor « 1 »; nor does a visitor on the black bar')]
    public function notForEveryone(): void
    {
        $this->checked(1);
        $this->canManage = false;

        self::assertSame(['', '', []], [$this->notices(), $this->blackBar(), $this->barStyles(true)]);
    }
}
