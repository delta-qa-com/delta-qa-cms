<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress\Tests\Unit;

use Brain\Monkey\Functions;
use DeltaQa\WordPress\Linking;
use DeltaQa\WordPress\OptionConnectionStore;
use DeltaQa\WordPress\PendingJudgement;
use DeltaQa\WordPress\Tests\Support\FakeTransport;
use DeltaQa\WordPress\Tests\Support\WordPressTestCase;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Campaign;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Endpoint;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Model\Cms;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\OAuth\Connection;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * The notice of the admin, the « 1 » of the black bar and of the menu: the last verification of the site waits for
 * the person's judgement.
 */
final class PendingJudgementUnitTest extends WordPressTestCase
{
    private const APP = 'https://app.delta-qa.test';

    private const VERIFICATION = 'https://app.delta-qa.test/workspaces/w-1/comparisons/cmp-7';

    private FakeTransport $delta;

    private PendingJudgement $judgement;

    private bool $canManage = true;

    protected function setUp(): void
    {
        parent::setUp();
        Functions\when('current_user_can')->alias(fn (string $capability): bool => $capability === 'manage_options' && $this->canManage);
        $this->options[Linking::SITE_OPTION] = ['id' => 'site-1', 'url' => 'https://shop.example/', 'api' => self::APP . '/api/cms/v1'];
        (new OptionConnectionStore())->save(new Connection('client-1', 'dqo_access', 'dqr_refresh', new \DateTimeImmutable('+1 hour')));
        $this->delta = new FakeTransport();
        $this->judgement = new PendingJudgement(new Linking(Endpoint::forApp(self::APP), $this->delta, new OptionConnectionStore()), Campaign::inAdmin(Cms::Wordpress, self::APP), $this->errorLog());
    }

    /**
     * Delta-QA answers the site, its last verification as given.
     *
     * @param array<string, mixed>|null $last
     */
    private function deltaAnswers(?array $last): void
    {
        $site = [
            'id' => 'site-1', 'url' => 'https://shop.example/', 'name' => 'Boutique', 'cms' => 'WORDPRESS',
            'cmsVersion' => '6.9', 'language' => 'fr-FR', 'timezone' => 'Europe/Paris',
            'autoVerify' => ['core' => true, 'extensions' => true, 'theme' => true],
        ];
        $this->delta->answer(200, $last === null ? $site : $site + ['lastVerification' => $last]);
    }

    /**
     * @param list<string> $launches
     *
     * @return array<string, mixed>
     */
    private static function verification(int $pendingPages, array $launches): array
    {
        return ['id' => 'cmp-7', 'completedAt' => '2026-12-20T02:10:00Z', 'pendingPages' => $pendingPages, 'url' => self::VERIFICATION, 'launches' => $launches];
    }

    private function notice(): string
    {
        ob_start();
        $this->judgement->notice();

        return (string) ob_get_clean();
    }

    private function bar(): \WP_Admin_Bar
    {
        $bar = new \WP_Admin_Bar();
        $this->judgement->adminBar($bar);

        return $bar;
    }

    #[Test]
    #[TestDox('an admin page never calls Delta-QA: a stale state plans one read by WP-Cron, then waits two minutes before planning another')]
    public function neverBlocking(): void
    {
        $this->judgement->refreshIfStale();
        $this->judgement->refreshIfStale();

        self::assertSame([], $this->delta->calls());
        self::assertCount(1, $this->events);
        self::assertSame(PendingJudgement::HOOK, $this->events[0]['hook']);
    }

    #[Test]
    #[TestDox('a page changed after an update: the yellow notice names the update and links to the verification; « 1 » on the black bar and on the menu, in the markup of the counters of WordPress')]
    public function onePageChanged(): void
    {
        $this->deltaAnswers(self::verification(1, ['WooCommerce 9.4 → 9.5']));

        $this->judgement->refresh();

        self::assertSame(
            '<div class="notice notice-warning"><p>Delta-QA: a page changed after WooCommerce 9.5. Review the change: an enhancement, or a regression?'
            . ' <a href="' . self::VERIFICATION . '" target="_blank" rel="noopener">Review the changes</a></p></div>',
            $this->notice(),
        );
        $node = $this->bar()->nodes['delta-qa'] ?? null;
        self::assertIsArray($node);
        self::assertIsString($node['title']);
        self::assertStringContainsString('<span class="ab-label awaiting-mod pending-count count-1" aria-hidden="true">1</span>', $node['title']);
        self::assertSame('https://shop.example/wp-admin/admin.php?page=delta-qa', $node['href']);
        self::assertSame('Delta-QA <span class="awaiting-mod count-1"><span class="pending-count" aria-hidden="true">1</span></span>', PendingJudgement::menuTitle('Delta-QA'));
        self::assertSame(['GET https://app.delta-qa.test/api/cms/v1/sites/site-1'], $this->delta->calls());
    }

    /**
     * The styles the plugin adds to the stylesheet of the black bar, as WordPress would print them.
     *
     * @return list<string>
     */
    private function barStyles(bool $barShows = true): array
    {
        $styles = [];
        Functions\when('is_admin_bar_showing')->justReturn($barShows);
        Functions\when('wp_add_inline_style')->alias(function (string $handle, string $css) use (&$styles): bool {
            self::assertSame('admin-bar', $handle);
            $styles[] = $css;

            return true;
        });
        $this->judgement->style();

        return $styles;
    }

    #[Test]
    #[TestDox('the « 1 » of the black bar is a round badge in the colour of the admin colour scheme of the person: no colour written')]
    public function badgeInTheColourOfTheScheme(): void
    {
        $this->deltaAnswers(self::verification(1, ['WooCommerce 9.4 → 9.5']));
        $this->judgement->refresh();
        $this->judgement->registerScreens();

        $styles = $this->barStyles();

        self::assertNotFalse(has_action('admin_enqueue_scripts', [$this->judgement, 'style']));
        self::assertCount(1, $styles);
        self::assertStringContainsString('#wp-admin-bar-delta-qa .awaiting-mod', $styles[0]);
        self::assertStringContainsString('border-radius:9px', $styles[0]);
        self::assertStringContainsString('background:var(--wp-admin-theme-color)', $styles[0]);
        self::assertDoesNotMatchRegularExpression('/#[0-9a-f]{3,8}\b|rgba?\(|hsla?\(/i', $styles[0]);
    }

    #[Test]
    #[TestDox('no verification waits for a judgement, or no black bar: no badge, no style')]
    public function noBadgeWithoutAJudgement(): void
    {
        $this->deltaAnswers(self::verification(0, ['WooCommerce 9.4 → 9.5']));
        $this->judgement->refresh();
        self::assertSame([], $this->barStyles());

        $this->deltaAnswers(self::verification(1, ['WooCommerce 9.4 → 9.5']));
        $this->judgement->refresh();
        self::assertSame([], $this->barStyles(false));
    }

    #[Test]
    #[TestDox('several pages, several updates grouped in one verification: the number of pages, each update by its new version')]
    public function severalPagesAndUpdates(): void
    {
        $this->deltaAnswers(self::verification(3, ['WooCommerce 9.4 → 9.5, Yoast SEO 24.0 → 24.1', 'WordPress 6.8 → 6.9']));

        $this->judgement->refresh();

        self::assertStringContainsString('Delta-QA: 3 pages changed after WooCommerce 9.5, Yoast SEO 24.1, WordPress 6.9. Review the change: an enhancement', $this->notice());
        self::assertStringContainsString('>1</span>', PendingJudgement::menuTitle('Delta-QA'));
    }

    #[Test]
    #[TestDox('« Check now » alone launched it: the notice names no update')]
    public function verifiedNow(): void
    {
        $this->deltaAnswers(self::verification(1, []));

        $this->judgement->refresh();

        self::assertStringContainsString('Delta-QA: a page changed at the latest check. Review the change: an enhancement', $this->notice());
    }

    #[Test]
    #[TestDox('once judged in Delta-QA, the notice and the « 1 » leave at the next read; the bar keeps its link to the page of the plugin')]
    public function judged(): void
    {
        $this->deltaAnswers(self::verification(1, ['WooCommerce 9.4 → 9.5']));
        $this->judgement->refresh();
        $this->deltaAnswers(self::verification(0, ['WooCommerce 9.4 → 9.5']));

        $this->judgement->refresh();

        self::assertSame('', $this->notice());
        self::assertSame('Delta-QA', PendingJudgement::menuTitle('Delta-QA'));
        $node = $this->bar()->nodes['delta-qa'] ?? null;
        self::assertIsArray($node);
        self::assertIsString($node['title']);
        self::assertStringNotContainsString('pending-count', $node['title']);
    }

    #[Test]
    #[TestDox('no change, or no verification yet: nothing to say')]
    public function nothingToSay(): void
    {
        $this->deltaAnswers(self::verification(0, ['WooCommerce 9.4 → 9.5']));
        $this->judgement->refresh();
        self::assertSame('', $this->notice());

        $this->deltaAnswers(null);
        $this->judgement->refresh();
        self::assertSame('', $this->notice());
        self::assertArrayNotHasKey(PendingJudgement::OPTION, $this->options);
    }

    #[Test]
    #[TestDox('Delta-QA out of reach: the state read before stays, the failure is written in the error log, without the access')]
    public function unreachable(): void
    {
        $this->deltaAnswers(self::verification(1, ['WooCommerce 9.4 → 9.5']));
        $this->judgement->refresh();
        $this->delta->answer(503, ['code' => 'UNAVAILABLE', 'message' => 'Delta-QA is restarting.', 'params' => [], 'ticket' => 'T-3']);

        $this->judgement->refresh();

        self::assertStringContainsString('a page changed after WooCommerce 9.5', $this->notice());
        self::assertCount(1, $this->logged);
        self::assertStringContainsString('UNAVAILABLE, ticket T-3', $this->logged[0]);
        self::assertStringNotContainsString('dqo_access', $this->logged[0]);
    }

    #[Test]
    #[TestDox('the site deleted in Delta-QA: the state is forgotten, nothing shows any more')]
    public function deletedThere(): void
    {
        $this->deltaAnswers(self::verification(1, ['WooCommerce 9.4 → 9.5']));
        $this->judgement->refresh();
        $this->delta->answer(404, ['code' => 'SITE_NOT_FOUND', 'message' => 'No such site.', 'params' => ['siteId' => 'site-1'], 'ticket' => 'T-4']);

        $this->judgement->refresh();

        self::assertSame('', $this->notice());
        self::assertSame([], $this->bar()->nodes);
        self::assertSame([], $this->logged);
    }

    #[Test]
    #[TestDox('a site not linked, or a person who cannot manage it: nothing read, nothing shown')]
    public function notForThem(): void
    {
        $this->deltaAnswers(self::verification(1, ['WooCommerce 9.4 → 9.5']));
        $this->judgement->refresh();

        $this->canManage = false;
        $this->judgement->refreshIfStale();
        self::assertSame('', $this->notice());
        self::assertSame([], $this->bar()->nodes);
        self::assertSame([], $this->events);

        $this->canManage = true;
        unset($this->options[Linking::SITE_OPTION]);
        $this->judgement->refreshIfStale();
        self::assertSame('', $this->notice());
        self::assertSame([], $this->bar()->nodes);
        self::assertSame([], $this->events);
    }

    #[Test]
    #[TestDox('the name of an update is text, never markup')]
    public function escaped(): void
    {
        $this->deltaAnswers(self::verification(1, ['<img src=x onerror=alert(1)> 1.0 → 2.0']));

        $this->judgement->refresh();

        self::assertStringNotContainsString('<img', $this->notice());
        self::assertStringContainsString('&lt;img src=x onerror=alert(1)&gt; 2.0', $this->notice());
    }
}
