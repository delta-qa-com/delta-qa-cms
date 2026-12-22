<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress\Tests\Unit;

use Brain\Monkey\Functions;
use DeltaQa\WordPress\AdminPage;
use DeltaQa\WordPress\Tests\Support\PluginTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * The updates of the site, whatever makes them: a person in the admin, WordPress by itself, an archive, FTP. Each is
 * told once to Delta-QA, from WP-Cron, never while a page loads.
 */
final class UpdatesUnitTest extends PluginTestCase
{
    private const REPORT = 'delta_qa_report_updates';

    private const HOURLY = 'delta_qa_hourly';

    private const WOO_9_5 = ['name' => 'WooCommerce', 'from' => '9.4', 'to' => '9.5'];

    /** @var array<string, list<object>> what WordPress says it installed by itself, and how each ended */
    private array $automaticUpdates = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->connected();
    }

    /**
     * WordPress updates by itself: it names what it installs, installs it, then says an update has ended.
     *
     * @param mixed $result as WordPress notes it: true, the new version of WordPress itself, or an error
     */
    private function wordPressUpdates(string $type, object $item, \Closure $install, mixed $result = true): void
    {
        $this->happens('pre_auto_update', $type, $item, ABSPATH);
        $install();
        $this->updated(['action' => 'update', 'type' => $type]);
        $this->automaticUpdates[$type][] = (object) ['item' => $item, 'result' => $result, 'name' => 'as WordPress names it', 'messages' => []];
    }

    /** WordPress installs WooCommerce 9.5 by itself. */
    private function wordPressUpdatesWooCommerce(): void
    {
        $this->wordPressUpdates('plugin', (object) ['plugin' => self::WOOCOMMERCE, 'new_version' => '9.5'], fn () => $this->updatePlugin(self::WOOCOMMERCE, '9.5'));
    }

    /** Every update WordPress makes by itself is over: it says so, in the process that made them. */
    private function automaticUpdatesEnd(): void
    {
        $this->happens('automatic_updates_complete', $this->automaticUpdates);
    }

    /**
     * @param array{name: string, from: string, to: string} ...$items
     *
     * @return array{kind: string, automatic: bool, items: array<array-key, array{name: string, from: string, to: string}>}
     */
    private static function update(string $kind, bool $automatic, array ...$items): array
    {
        return ['kind' => $kind, 'automatic' => $automatic, 'items' => $items];
    }

    #[Test]
    #[TestDox('a person updates two plugins: nothing is sent while the updates run, one call names both two minutes after the last')]
    public function byAPerson(): void
    {
        $this->pluginUpdated(self::WOOCOMMERCE, '9.5');
        $this->timePasses(60);
        $this->pluginUpdated(self::YOAST, '24.1');
        self::assertSame([], $this->deltaQa->calls);
        self::assertEqualsWithDelta(120, $this->plannedIn(self::REPORT), 2);

        $this->told();

        self::assertSame([self::update('EXTENSION', false, self::WOO_9_5, ['name' => 'Yoast SEO', 'from' => '24.0', 'to' => '24.1'])], $this->deltaQa->updates);
        self::assertNull($this->plannedIn(self::REPORT));
        $this->cron(7200);
        self::assertCount(1, $this->deltaQa->updates, 'told once');
    }

    #[Test]
    #[TestDox('updates WordPress makes by itself are told as automatic, all in one call: one check visits them; the next one a person makes is not')]
    public function byWordPress(): void
    {
        $this->wordPressUpdatesWooCommerce();
        $this->wordPressUpdates('theme', (object) ['theme' => 'storefront', 'new_version' => '4.7'], fn () => $this->updateTheme('storefront', 'Storefront', '4.7'));
        $this->wordPressUpdates('core', (object) ['version' => '7.2', 'current' => '7.2'], fn () => $this->updateWordPress('7.2'));
        $this->wordPressUpdates('translation', (object) ['language' => 'fr_FR', 'version' => '7.2'], static fn () => null);
        $this->told();

        $core = ['name' => 'WordPress', 'from' => '7.1', 'to' => '7.2'];
        $theme = ['name' => 'Storefront', 'from' => '4.6', 'to' => '4.7'];
        self::assertSame([self::update('CORE', true, $core, self::WOO_9_5, $theme)], $this->deltaQa->updates);

        $this->deltaQa->checkFinishes();
        $this->pluginUpdated(self::WOOCOMMERCE, '9.6');
        $this->told();
        self::assertSame(self::update('EXTENSION', false, ['name' => 'WooCommerce', 'from' => '9.5', 'to' => '9.6']), $this->deltaQa->updates[1]);
    }

    #[Test]
    #[TestDox('the automatic updates are over: Delta-QA is told at once, for one of them may leave a site that runs nothing any more')]
    public function endOfTheAutomaticUpdates(): void
    {
        $this->wordPressUpdatesWooCommerce();
        $this->wordPressUpdates('core', (object) ['version' => '7.2', 'current' => '7.2'], fn () => $this->updateWordPress('7.2'), '7.2');
        self::assertSame([], $this->deltaQa->calls);

        $this->automaticUpdatesEnd();

        $told = [self::update('CORE', true, ['name' => 'WordPress', 'from' => '7.1', 'to' => '7.2'], self::WOO_9_5)];
        self::assertSame($told, $this->deltaQa->updates);
        $this->told();
        self::assertSame($told, $this->deltaQa->updates, 'told once');
    }

    #[Test]
    #[TestDox('Delta-QA out of reach when they are over: they are told again by themselves')]
    public function outOfReachAtTheEndOfTheAutomaticUpdates(): void
    {
        $this->deltaQa->cut('GET site');
        $this->wordPressUpdatesWooCommerce();
        $this->automaticUpdatesEnd();
        self::assertEqualsWithDelta(300, $this->plannedIn(self::REPORT), 2);

        $this->deltaQa->accept('GET site');
        $this->timePasses(300);
        $this->cron();

        self::assertSame([self::update('EXTENSION', true, self::WOO_9_5)], $this->deltaQa->updates);
    }

    /**
     * @return iterable<string, array{string, object, \Closure(self): void, mixed}>
     */
    public static function automaticUpdates(): iterable
    {
        yield 'WordPress' => ['core', (object) ['version' => '7.2', 'current' => '7.2'], static fn (self $test) => $test->updateWordPress('7.2'), '7.2'];
        yield 'a plugin' => ['plugin', (object) ['plugin' => self::WOOCOMMERCE, 'new_version' => '9.5'], static fn (self $test) => $test->updatePlugin(self::WOOCOMMERCE, '9.5'), true];
        yield 'the theme' => ['theme', (object) ['theme' => 'storefront', 'new_version' => '4.7'], static fn (self $test) => $test->updateTheme('storefront', 'Storefront', '4.7'), true];
    }

    /**
     * @param \Closure(self): void $install
     */
    #[Test]
    #[DataProvider('automaticUpdates')]
    #[TestDox('$_dataName updated by WordPress itself, and told later: it is still an automatic update')]
    public function toldLater(string $type, object $item, \Closure $install, mixed $result): void
    {
        $this->deltaQa->cut('GET site');
        $this->wordPressUpdates($type, $item, fn () => $install($this), $result);
        $this->automaticUpdatesEnd();
        $this->deltaQa->accept('GET site');
        $this->timePasses(300);
        $this->cron();

        self::assertSame([true], array_column($this->deltaQa->updates, 'automatic'));
    }

    #[Test]
    #[TestDox('an automatic update that failed and could not be taken back moved the site all the same: told as automatic')]
    public function neverTakenBack(): void
    {
        $this->wordPressUpdates(
            'plugin',
            (object) ['plugin' => self::WOOCOMMERCE, 'new_version' => '9.5'],
            fn () => $this->updatePlugin(self::WOOCOMMERCE, '9.5'),
            new \WP_Error('plugin_update_fatal_error_rollback_failed', 'The previously installed version could not be restored.'),
        );
        $this->automaticUpdatesEnd();

        self::assertSame([self::update('EXTENSION', true, self::WOO_9_5)], $this->deltaQa->updates);
    }

    #[Test]
    #[TestDox('this very plugin among them: nothing runs in that process, whose classes are those of the version before')]
    public function endOfTheAutomaticUpdatesOfThePlugin(): void
    {
        $this->wordPressUpdatesWooCommerce();
        $this->wordPressUpdates('plugin', (object) ['plugin' => 'delta-qa/delta-qa.php', 'new_version' => '9.9.9'], static fn () => null);
        $this->automaticUpdatesEnd();
        self::assertSame([], $this->deltaQa->calls);

        $this->told();
        self::assertSame([self::update('EXTENSION', true, self::WOO_9_5)], $this->deltaQa->updates);
    }

    #[Test]
    #[TestDox('a bug of the plugin there goes to the log: WordPress ends its updates, and releases their lock')]
    public function bugAtTheEndOfTheAutomaticUpdates(): void
    {
        $this->wordPressUpdatesWooCommerce();
        Functions\when('get_plugins')->alias(static function (): never {
            throw new \LogicException('a bug');
        });

        $this->automaticUpdatesEnd();

        self::assertCount(1, $this->logged());
        self::assertStringContainsString('LogicException: a bug', $this->logged()[0]);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function failures(): iterable
    {
        yield 'a fatal error: WordPress puts the version before back' => [new \WP_Error('plugin_update_fatal_error_rollback_successful', 'The previously installed version has been restored.')];
        yield 'files that cannot be written' => [false];
        yield 'a package that never came' => [null];
    }

    #[Test]
    #[DataProvider('failures')]
    #[TestDox('an automatic update that failed moved nothing: nothing is told; made by a person later, it is the one of a person')]
    public function takenBack(mixed $result): void
    {
        $this->wordPressUpdates('plugin', (object) ['plugin' => self::WOOCOMMERCE, 'new_version' => '9.5'], static fn () => null, $result);
        $this->wordPressUpdates('plugin', (object) ['plugin' => self::YOAST, 'new_version' => '24.1'], fn () => $this->updatePlugin(self::YOAST, '24.1'));
        $this->automaticUpdatesEnd();
        self::assertSame([self::update('EXTENSION', true, ['name' => 'Yoast SEO', 'from' => '24.0', 'to' => '24.1'])], $this->deltaQa->updates);

        $this->deltaQa->checkFinishes();
        $this->pluginUpdated(self::WOOCOMMERCE, '9.5');
        $this->told();

        self::assertSame(self::update('EXTENSION', false, self::WOO_9_5), $this->deltaQa->updates[1]);
    }

    #[Test]
    #[TestDox('the version WordPress installed, taken back then put again by a person, is the one of a person')]
    public function putAgainByAPerson(): void
    {
        $this->wordPressUpdatesWooCommerce();
        $this->automaticUpdatesEnd();
        foreach (['9.4', '9.5'] as $version) {
            $this->deltaQa->checkFinishes();
            $this->pluginUpdated(self::WOOCOMMERCE, $version);
            $this->told();
        }

        self::assertSame([true, false, false], array_column($this->deltaQa->updates, 'automatic'));
    }

    #[Test]
    #[TestDox('looked at while WordPress is about to install it by itself, a version is still the one of WordPress')]
    public function lookedAtJustBefore(): void
    {
        $this->happens('admin_init');
        $this->wordPressUpdates('plugin', (object) ['plugin' => self::WOOCOMMERCE, 'new_version' => '9.5'], function (): void {
            $this->cron();
            $this->updatePlugin(self::WOOCOMMERCE, '9.5');
        });
        $this->told();

        self::assertSame([true], array_column($this->deltaQa->updates, 'automatic'));
    }

    #[Test]
    #[TestDox('WordPress updated by a person is told from its version before to the one its files say')]
    public function core(): void
    {
        $this->updateWordPress('7.2');
        $this->updated(['action' => 'update', 'type' => 'core']);
        $this->told();

        self::assertSame([self::update('CORE', false, ['name' => 'WordPress', 'from' => '7.1', 'to' => '7.2'])], $this->deltaQa->updates);
    }

    #[Test]
    #[TestDox('an archive sent over an installed plugin is an update, though WordPress calls it an install')]
    public function archive(): void
    {
        $this->updatePlugin(self::WOOCOMMERCE, '9.5');
        $this->updated(['action' => 'install', 'type' => 'plugin']);
        $this->told();

        self::assertSame([self::update('EXTENSION', false, self::WOO_9_5)], $this->deltaQa->updates);
    }

    #[Test]
    #[TestDox('files changed by FTP or by Git are told within the hour, though WordPress says nothing; an admin page plans the look once')]
    public function byFtp(): void
    {
        $this->happens('admin_init');
        $this->timePasses(1800);
        $this->happens('admin_init');
        self::assertSame([self::HOURLY], array_column($this->events, 'hook'));
        $this->updateTheme('storefront-child', 'GoodDeal &amp; Co', '1.1');

        $this->cron(3600);

        self::assertSame([self::update('THEME', false, ['name' => 'GoodDeal & Co', 'from' => '1.0', 'to' => '1.1'])], $this->deltaQa->updates);
        self::assertNotNull($this->plannedIn(self::HOURLY));
    }

    #[Test]
    #[TestDox('a plugin the site does not run changes no page: its update is not told; once activated, the next one is')]
    public function inactive(): void
    {
        $this->pluginUpdated(self::HELLO, '1.8');
        $this->told();
        self::assertSame([], $this->sent());

        $this->options['active_plugins'] = [self::WOOCOMMERCE, self::YOAST, self::HELLO];
        $this->happens('activated_plugin', self::HELLO);
        $this->told();
        self::assertSame([], $this->sent());

        $this->pluginUpdated(self::HELLO, '1.9');
        $this->told();
        self::assertSame([self::update('EXTENSION', false, ['name' => 'Hello Dolly', 'from' => '1.8', 'to' => '1.9'])], $this->deltaQa->updates);
    }

    #[Test]
    #[TestDox('looked at while an update replaces their files, a plugin and a theme are not lost: they are told once the files are back')]
    public function filesMissing(): void
    {
        $woocommerce = $this->plugins[self::WOOCOMMERCE];
        unset($this->plugins[self::WOOCOMMERCE]);
        self::removeFiles(ABSPATH . 'wp-content/themes/storefront');
        $this->happens('admin_init');
        $this->cron();
        self::assertSame([], $this->deltaQa->calls);

        $this->plugins[self::WOOCOMMERCE] = $woocommerce;
        $this->updateTheme('storefront', 'Storefront', '4.7');
        $this->pluginUpdated(self::WOOCOMMERCE, '9.5');
        $this->told();
        self::assertSame([self::update('EXTENSION', false, self::WOO_9_5, ['name' => 'Storefront', 'from' => '4.6', 'to' => '4.7'])], $this->deltaQa->updates);
    }

    #[Test]
    #[TestDox('the hourly look leaves an update that has just ended to its own report: the next one of the same bulk comes with it')]
    public function hourlyLookDuringABulk(): void
    {
        $this->happens('admin_init');
        $this->pluginUpdated(self::WOOCOMMERCE, '9.5');
        $this->cron();
        self::assertSame([], $this->deltaQa->updates);

        $this->pluginUpdated(self::YOAST, '24.1');
        $this->told();
        self::assertCount(1, $this->deltaQa->updates);
    }

    #[Test]
    #[TestDox('another theme chosen is noted as it is: its next update is told from there')]
    public function themeSwitched(): void
    {
        $this->theme = ['twentytwentysix', 'twentytwentysix'];
        $this->updateTheme('twentytwentysix', 'Twenty Twenty-Six', '1.0');
        $this->happens('switch_theme', 'Twenty Twenty-Six');
        $this->told();
        self::assertSame([], $this->sent());

        $this->updateTheme('twentytwentysix', 'Twenty Twenty-Six', '1.1');
        $this->updated(['action' => 'update', 'type' => 'theme']);
        $this->told();
        self::assertSame([self::update('THEME', false, ['name' => 'Twenty Twenty-Six', 'from' => '1.0', 'to' => '1.1'])], $this->deltaQa->updates);
    }

    #[Test]
    #[TestDox('a plugin a network runs on all its sites is one of this site')]
    public function network(): void
    {
        Functions\when('is_multisite')->justReturn(true);
        $this->siteOptions['active_sitewide_plugins'] = [self::HELLO => 1797940000];
        $this->happens('activated_plugin', self::HELLO, true);
        $this->told();

        $this->pluginUpdated(self::HELLO, '1.8');
        $this->told();
        self::assertSame([self::update('EXTENSION', false, ['name' => 'Hello Dolly', 'from' => '1.7.2', 'to' => '1.8'])], $this->deltaQa->updates);
    }

    #[Test]
    #[TestDox('dozens of plugins that wait: the page names the latest five')]
    public function manyWaiting(): void
    {
        for ($plugin = 1; $plugin <= 7; ++$plugin) {
            $this->plugins['p' . $plugin . '.php'] = ['Name' => 'Plugin ' . $plugin, 'Version' => '1.0'];
            $this->options['active_plugins'] = array_keys($this->plugins);
        }
        $this->happens('activated_plugin');
        $this->told();
        for ($plugin = 1; $plugin <= 7; ++$plugin) {
            $this->updatePlugin('p' . $plugin . '.php', '1.1');
        }
        $this->updated(['action' => 'update', 'type' => 'plugin']);
        $this->deltaQa->cut('GET site');
        $this->told();

        self::assertStringContainsString('after Plugin 3 1.0 → 1.1, Plugin 4 1.0 → 1.1, Plugin 5 1.0 → 1.1, Plugin 6 1.0 → 1.1, Plugin 7 1.0 → 1.1 and others yet.', $this->page());
    }

    #[Test]
    #[TestDox('WP-Cron refuses a task: the log says it — unless another request has just planned the same one')]
    public function taskRefused(): void
    {
        Functions\when('wp_schedule_single_event')->justReturn(new \WP_Error('duplicate_event', 'A duplicate event already exists.'));
        $this->updated(['action' => 'update', 'type' => 'plugin']);
        self::assertSame([], $this->logged());

        Functions\when('wp_schedule_single_event')->justReturn(new \WP_Error('could_not_set', 'The cron event list could not be saved.'));
        $this->updated(['action' => 'update', 'type' => 'plugin']);
        self::assertCount(1, $this->logged());
        self::assertStringContainsString('WP-Cron refused the task delta_qa_report_updates: The cron event list could not be saved.', $this->logged()[0]);
    }

    #[Test]
    #[TestDox('a process that has just updated the site runs no task of the plugin: its own files may be the ones replaced')]
    public function neverInTheSameProcess(): void
    {
        $this->happens('admin_init');
        $this->updated(['action' => 'update', 'type' => 'plugin', 'plugins' => ['delta-qa/delta-qa.php']]);
        $this->updatePlugin(self::WOOCOMMERCE, '9.5');
        foreach ([self::REPORT, self::HOURLY, 'delta_qa_read_site'] as $task) {
            $this->happens($task);
        }
        self::assertSame([], $this->deltaQa->calls);
        self::assertEqualsWithDelta(120, $this->plannedIn(self::REPORT), 2);

        $this->told();
        self::assertSame([self::update('EXTENSION', false, self::WOO_9_5)], $this->deltaQa->updates);
    }

    #[Test]
    #[TestDox('Delta-QA out of reach: the page says which updates wait and why, and they are told again by themselves')]
    public function outOfReach(): void
    {
        $this->deltaQa->cut('GET site');
        $this->pluginUpdated(self::WOOCOMMERCE, '9.5');
        $this->told();

        self::assertSame([], $this->deltaQa->updates);
        self::assertEqualsWithDelta(300, $this->plannedIn(self::REPORT), 2);
        self::assertStringContainsString('notice-warning inline"><p>Delta-QA has not checked your site after WooCommerce 9.4 → 9.5 yet. Delta-QA could not be reached. The plugin tries again by itself.</p>', $this->page());
        self::assertCount(1, $this->logged());

        $this->deltaQa->accept('GET site');
        $this->timePasses(300);
        $this->cron();
        self::assertSame([self::update('EXTENSION', false, self::WOO_9_5)], $this->deltaQa->updates);
        self::assertStringNotContainsString('9.5', $this->page());
        self::assertNull($this->plannedIn(self::REPORT));
    }

    #[Test]
    #[TestDox('an update made while the pages are being visited is told once the check is over, and the page says nothing of it')]
    public function busy(): void
    {
        $this->pluginUpdated(self::WOOCOMMERCE, '9.5');
        $this->told();
        $this->pluginUpdated(self::YOAST, '24.1');
        $this->told();
        self::assertStringNotContainsString('24.1', $this->page());

        $this->deltaQa->checkFinishes();
        $this->timePasses(300);
        $this->cron();
        self::assertSame(self::update('EXTENSION', false, ['name' => 'Yoast SEO', 'from' => '24.0', 'to' => '24.1']), $this->deltaQa->updates[2]);
        self::assertTrue($this->deltaQa->isChecking());
    }

    #[Test]
    #[TestDox('an update Delta-QA refuses for good is said on the page until a check follows it, and not told again')]
    public function refused(): void
    {
        $this->deltaQa->refuse('POST updates', 402, 'PLAN_LIMIT_REACHED', params: ['limit' => 'CHECKPOINTS']);
        $this->pluginUpdated(self::WOOCOMMERCE, '9.5');
        $this->told();
        $this->cron(7200);

        self::assertCount(1, array_keys($this->deltaQa->calls, 'POST updates', true));
        self::assertStringContainsString('notice-error inline"><p>' . htmlspecialchars('Delta-QA did not check your site after WooCommerce 9.4 → 9.5. This month\'s checkpoints are used up: checks resume on the 1st of next month, or as soon as you move to a higher plan. The next check will show what changed.') . '</p>', $this->page());

        $this->deltaQa->accept('POST updates');
        $this->ends('admin_post_' . AdminPage::VERIFY_NOW_ACTION);
        self::assertStringNotContainsString('did not check', $this->page());
    }

    #[Test]
    #[TestDox('WP-Cron stopped: the page says it once a visit has not started it, and says it no more once it runs')]
    public function scheduledTasksStopped(): void
    {
        $this->happens('admin_init');
        $this->timePasses(3 * 3600 - 60);
        $this->page();
        $this->timePasses(1200);
        self::assertStringNotContainsString('scheduled tasks', $this->page(), 'a night without a visitor: this very visit starts WP-Cron');
        $this->timePasses(300);
        self::assertStringNotContainsString('scheduled tasks', $this->page(), 'it gets the time to run');

        $this->timePasses(301);
        self::assertStringContainsString('notice-warning inline"><p>' . htmlspecialchars('The scheduled tasks of this site have not run for several hours: Delta-QA does not know about its latest updates, and has not checked them.'), $this->page());

        $this->cron();
        self::assertStringNotContainsString('scheduled tasks', $this->page());
        $this->timePasses(5 * 3600);
        self::assertStringNotContainsString('scheduled tasks', $this->page(), 'another night');
    }

    #[Test]
    #[TestDox('nights without a visitor, WP-Cron that runs all day: the first page of each morning says nothing')]
    public function quietNights(): void
    {
        $this->happens('admin_init');
        foreach (['Monday', 'Tuesday', 'Wednesday'] as $morning) {
            $this->timePasses(10 * 3600);
            self::assertStringNotContainsString('scheduled tasks', $this->page(), $morning);
            for ($hour = 1; $hour <= 8; ++$hour) {
                $this->cron(3600);
            }
        }
    }

    #[Test]
    #[TestDox('a report of updates that never leaves says WP-Cron stopped as well')]
    public function reportNeverLeaves(): void
    {
        $this->pluginUpdated(self::WOOCOMMERCE, '9.5');
        $this->timePasses(4 * 3600);
        $this->page();
        $this->timePasses(601);

        self::assertStringContainsString('scheduled tasks', $this->page());
    }

    #[Test]
    #[TestDox('the person unticked the box: the update is told, no check follows, and there is nothing to say')]
    public function untickedBox(): void
    {
        $this->deltaQa->boxes['extensions'] = false;
        $this->pluginUpdated(self::WOOCOMMERCE, '9.5');
        $this->told();

        self::assertFalse($this->deltaQa->isChecking());
        self::assertStringNotContainsString('9.5', $this->page());
        self::assertSame([], $this->logged());
    }

    #[Test]
    #[TestDox('a copy of the site — a staging — tells nothing and withdraws nothing: the connection is the one of the original')]
    public function copyOfTheSite(): void
    {
        $this->home = 'https://staging.gooddeal.example';
        $this->happens('admin_init');
        $this->pluginUpdated(self::WOOCOMMERCE, '9.5');
        $this->cron(3600);

        self::assertSame([], $this->deltaQa->calls);
        self::assertCount(1, $this->deltaQa->grants);
        $page = $this->page();
        self::assertStringContainsString('This site was connected to Delta-QA at another address, so nothing is checked here.', $page);
        self::assertStringContainsString('data-delta-qa-connect', $page);
    }

    #[Test]
    #[TestDox('the security keys changed: WP-Cron does not break, the log says it once, the page offers to connect again')]
    public function keysChanged(): void
    {
        $this->salt = 'other-keys';
        $this->pluginUpdated(self::WOOCOMMERCE, '9.5');
        $this->told();
        $this->cron(7200);

        self::assertCount(1, $this->logged());
        self::assertStringContainsString('its connection is locked with the security keys of the site, and these keys changed.', $this->page());
        self::assertStringContainsString('data-delta-qa-connect', $this->page());
        self::assertSame([], $this->deltaQa->calls);
    }

    #[Test]
    #[TestDox('the site changes its title: it is declared again within the hour, in the language of the site, not of the person')]
    public function declaredAgain(): void
    {
        $this->happens('admin_init');
        $this->title = 'GoodDeal &amp; fils';
        $this->userLocale = 'en_US';

        $this->cron(3600);

        self::assertSame(['GoodDeal & fils', 'fr-FR'], [$this->deltaQa->declared['name'], $this->deltaQa->declared['language']]);
        $this->cron(7200);
        self::assertCount(1, array_keys($this->deltaQa->calls, 'PUT site', true), 'once');
    }

    #[Test]
    #[TestDox('the plugin deactivated leaves no task behind it')]
    public function deactivated(): void
    {
        $this->happens('admin_init');
        $this->pluginUpdated(self::WOOCOMMERCE, '9.5');

        $this->happens('deactivate_' . realpath(self::PLUGIN));

        self::assertSame([], $this->events);
    }

    #[Test]
    #[TestDox('a site never connected plans nothing by itself, and tells nothing')]
    public function neverConnected(): void
    {
        $this->isNotConnected();
        $this->happens('admin_init');
        self::assertNull($this->plannedIn(self::HOURLY));

        $this->pluginUpdated(self::WOOCOMMERCE, '9.5');
        $this->told();
        self::assertSame([], $this->deltaQa->calls);
    }
}
