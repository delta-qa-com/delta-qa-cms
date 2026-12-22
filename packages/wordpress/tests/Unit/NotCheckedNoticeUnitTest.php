<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress\Tests\Unit;

use DeltaQa\WordPress\Tests\Support\PluginTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * What the admin says where updates are made, when the site is not checked: the first reason that holds, until the site
 * is checked again or the person hides it.
 */
final class NotCheckedNoticeUnitTest extends PluginTestCase
{
    private const HIDE = 'admin_post_delta_qa_hide_notice';

    protected function setUp(): void
    {
        parent::setUp();
        $this->connected();
    }

    /**
     * @phpstan-impure
     */
    private function notice(): string
    {
        return $this->printed('admin_notices');
    }

    /** The person chooses « Hide this message ». */
    private function hides(): void
    {
        self::assertSame(1, preg_match('~<a href="([^"]+)">Hide this message</a>~', $this->notice(), $link));
        parse_str((string) parse_url(htmlspecialchars_decode($link[1]), PHP_URL_QUERY), $query);
        self::assertSame('delta_qa_hide_notice', $query['action']);
        self::assertSame('nonce-of-delta_qa_hide_notice', $query['_wpnonce']);
        $get = [];
        foreach ($query as $name => $value) {
            $get[(string) $name] = $value;
        }
        $this->ends(self::HIDE, $get);
    }

    private function theLatestCheckFails(string $code): void
    {
        $this->deltaQa->checkFails($code);
        $this->siteIsReadAgain();
    }

    /**
     * @return iterable<string, array{\Closure(self): void, string}>
     */
    public static function reasons(): iterable
    {
        yield 'an update refused' => [static function (self $test): void {
            $test->deltaQa->refuse('POST updates', 402, 'PLAN_LIMIT_REACHED', params: ['limit' => 'CHECKPOINTS']);
            $test->pluginUpdated(self::WOOCOMMERCE, '9.5');
            $test->told();
        }, 'Delta-QA did not check your site after WooCommerce 9.4 → 9.5. This month\'s checkpoints are used up: checks resume on the 1st of next month, or as soon as you move to a higher plan. The next check will show what changed.'];
        yield 'the site suspended or archived there' => [static function (self $test): void {
            $test->deltaQa->suspends();
            $test->pluginUpdated(self::WOOCOMMERCE, '9.5');
            $test->told();
        }, 'Delta-QA did not check your site after WooCommerce 9.4 → 9.5. This site is suspended or archived in Delta-QA: reactivate or restore it there first. The next check will show what changed.'];
        yield 'the latest check failed' => [static function (self $test): void {
            $test->theLatestCheckFails('SCAN_NETWORK_ERROR');
        }, 'Delta-QA could not finish the latest check of your site. Your site was unreachable: network, DNS, certificate, or a redirect that never ends. Choose "Check now" to run it again.'];
        yield 'out of reach for two hours' => [static function (self $test): void {
            $test->deltaQa->cut('GET site');
            $test->pluginUpdated(self::WOOCOMMERCE, '9.5');
            $test->told();
            $test->timePasses(7200);
        }, 'Delta-QA has not checked your site after WooCommerce 9.4 → 9.5 yet. Delta-QA could not be reached. The plugin tries again by itself.'];
        yield 'the access refused' => [static function (self $test): void {
            $test->deltaQa->refuse('GET site', 403, 'FORBIDDEN');
            $test->pluginUpdated(self::WOOCOMMERCE, '9.5');
            $test->told();
        }, 'Delta-QA has not checked your site after WooCommerce 9.4 → 9.5 yet. Delta-QA refuses this site\'s connection: the person who connected it may have left the workspace, or lost their role in it. On the Delta-QA page, choose "Connect with another account".'];
        yield 'WP-Cron stopped' => [static function (self $test): void {
            $test->happens('admin_init');
            $test->timePasses(10801);
            self::assertSame('', $test->notice(), 'no one visited the site for hours: this very visit starts WP-Cron');
            $test->timePasses(601);
        }, 'The scheduled tasks of this site have not run for several hours: Delta-QA does not know about its latest updates, and has not checked them. Ask your host to run them (WP-Cron) at least once an hour. Meanwhile, choose "Check now" after each update.'];
    }

    /**
     * @param \Closure(self): void $happens
     */
    #[Test]
    #[DataProvider('reasons')]
    #[TestDox('« $sentence »')]
    public function notChecked(\Closure $happens, string $sentence): void
    {
        self::assertSame('', $this->notice());

        $happens($this);

        self::assertStringStartsWith(
            '<div class="notice notice-warning"><p>' . htmlspecialchars($sentence) . ' <a href="' . self::PAGE . '">Open the Delta-QA page</a> | ',
            $this->notice(),
        );
    }

    /**
     * @return iterable<string, array{string, \Closure(self): void}>
     */
    public static function endsOfTheLink(): iterable
    {
        yield 'the site removed in Delta-QA' => ['This site was removed from Delta-QA, so it is no longer checked.', static fn (self $test) => $test->deltaQa->removeSite()];
        yield 'its access withdrawn' => ['Delta-QA no longer accepts this site\'s connection, so this site is no longer checked. This happens when its access is withdrawn in Delta-QA, or when a backup of the site is restored.', static function (self $test): void {
            $test->deltaQa->withdrawAccess();
            // Refused, the access is renewed: Delta-QA refuses that as well.
            $test->deltaQa->refuse('GET site', 401, 'INVALID_TOKEN');
        }];
        yield 'the security keys changed' => ['This site needs to connect to Delta-QA again: its connection is locked with the security keys of the site, and these keys changed.', static function (self $test): void {
            $test->salt = 'other-keys';
        }];
        yield 'a copy at another address' => ['This site was connected to Delta-QA at another address, so nothing is checked here.', static function (self $test): void {
            $test->home = 'https://staging.gooddeal.example';
        }];
    }

    /**
     * @param \Closure(self): void $end
     */
    #[Test]
    #[DataProvider('endsOfTheLink')]
    #[TestDox('the link lost: « $sentence », and where to connect the site again')]
    public function linkLost(string $sentence, \Closure $end): void
    {
        $end($this);
        $this->siteIsReadAgain();

        $notice = $this->notice();
        self::assertStringStartsWith('<div class="notice notice-warning"><p>' . htmlspecialchars($sentence), $notice);
        self::assertStringContainsString('<a href="' . $this->home . '/wp-admin/admin.php?page=delta-qa">Connect to Delta-QA</a>', $notice);
        $this->hides();
        self::assertSame('', $this->notice(), 'hidden');

        $this->home = 'https://gooddeal.example';
        $this->deltaQa->accept('GET site');
        $this->connect();
        self::assertSame('', $this->notice(), 'connected again');
    }

    #[Test]
    #[TestDox('it shows where updates are made, in the admin of a site and in the one of a network, to who manages the site')]
    public function whereUpdatesAreMade(): void
    {
        $this->theLatestCheckFails('SCAN_NAVIGATION_TIMEOUT');

        foreach (['dashboard', 'plugins', 'themes', 'update-core'] as $screen) {
            $this->screen = $screen;
            self::assertStringContainsString('A page of your site took too long to respond.', $this->notice(), $screen);
            $this->screen = $screen . '-network';
            self::assertStringContainsString('A page of your site took too long to respond.', $this->printed('network_admin_notices'), $screen);
        }
        foreach (['edit-post', 'toplevel_page_delta-qa', null] as $screen) {
            $this->screen = $screen;
            self::assertSame('', $this->notice());
        }
        $this->screen = 'plugins';
        $this->canManage = false;
        self::assertSame('', $this->notice());
    }

    #[Test]
    #[TestDox('Delta-QA out of reach for a moment: nothing is said there, the update is told again within minutes')]
    public function outOfReachForAMoment(): void
    {
        $this->deltaQa->cut('GET site');
        $this->pluginUpdated(self::WOOCOMMERCE, '9.5');
        $this->told();
        $this->timePasses(3600);

        self::assertSame('', $this->notice());
    }

    #[Test]
    #[TestDox('it leaves by itself once the site is checked again')]
    public function checkedAgain(): void
    {
        $this->theLatestCheckFails('SCAN_NAVIGATION_TIMEOUT');
        self::assertNotSame('', $this->notice());

        $this->ends('admin_post_delta_qa_verify_now');

        self::assertSame('', $this->notice());
    }

    #[Test]
    #[TestDox('a person hides it: they are back where they were, and see it no more; another administrator still does')]
    public function hidden(): void
    {
        $this->theLatestCheckFails('SCAN_NAVIGATION_TIMEOUT');
        $this->referer = 'https://gooddeal.example/wp-admin/plugins.php';
        self::assertSame(1, preg_match('~<a href="([^"]+)">Hide this message</a></p>~', $this->notice(), $link));
        parse_str((string) parse_url(htmlspecialchars_decode($link[1]), PHP_URL_QUERY), $query);
        self::assertIsString($query['reason']);

        $answer = $this->ends(self::HIDE, ['reason' => $query['reason']]);

        self::assertSame([302, 'https://gooddeal.example/wp-admin/plugins.php'], [$answer->status, $answer->text()]);
        self::assertSame('', $this->notice());
        $this->person = 8;
        $this->hides();
        self::assertSame('', $this->notice());
        $this->person = 7;
        self::assertSame('', $this->notice());
        self::assertFalse($this->autoloaded['delta_qa_hidden'], 'read on a few pages of the admin, never on those a visitor opens');
    }

    #[Test]
    #[TestDox('a site never connected is told nothing of its scheduled tasks')]
    public function neverConnected(): void
    {
        $this->isNotConnected();
        $this->pluginUpdated(self::WOOCOMMERCE, '9.5');
        $this->timePasses(4 * 3600);
        $this->notice();
        $this->timePasses(601);

        self::assertSame('', $this->notice());
    }

    #[Test]
    #[TestDox('hidden, the same reason stays so, whatever the update; another reason is said')]
    public function hiddenUntilAnotherReason(): void
    {
        $this->deltaQa->refuse('POST updates', 402, 'PLAN_LIMIT_REACHED', params: ['limit' => 'CHECKPOINTS']);
        $this->pluginUpdated(self::WOOCOMMERCE, '9.5');
        $this->told();
        $this->hides();
        $this->pluginUpdated(self::YOAST, '24.1');
        $this->told();
        self::assertSame('', $this->notice());

        $this->deltaQa->refuse('POST updates', 409, 'SITE_WITHOUT_PAGE');
        $this->pluginUpdated(self::YOAST, '24.2');
        $this->told();
        self::assertStringContainsString('This site has no page to check', $this->notice());

        $this->hides();
        $this->deltaQa->removeSite();
        $this->siteIsReadAgain();
        self::assertStringContainsString('This site was removed from Delta-QA', $this->notice());
    }

    #[Test]
    #[TestDox('hidden, a check that fails for another reason is said')]
    public function hiddenThenAnotherFailure(): void
    {
        $this->theLatestCheckFails('SCAN_NAVIGATION_TIMEOUT');
        $this->hides();
        $this->theLatestCheckFails('SCAN_NAVIGATION_TIMEOUT');
        self::assertSame('', $this->notice());

        $this->theLatestCheckFails('SCAN_BOT_DETECTED');

        self::assertStringContainsString('Your site refused Delta-QA', $this->notice());
    }

    /**
     * @return iterable<string, array{\Closure(self): void, \Closure(self): void, string}> what the person hides, what happens next, how it is said
     */
    public static function whatComesNext(): iterable
    {
        $refused = static function (self $test): void {
            $test->deltaQa->refuse('POST updates', 402, 'PLAN_LIMIT_REACHED', params: ['limit' => 'CHECKPOINTS']);
            $test->pluginUpdated(self::WOOCOMMERCE, '9.5');
            $test->told();
        };
        $failed = static fn (self $test) => $test->theLatestCheckFails('SCAN_BOT_DETECTED');
        $outOfReach = static function (self $test): void {
            $test->deltaQa->cut('GET site');
            $test->pluginUpdated(self::WOOCOMMERCE, '9.5');
            $test->told();
            $test->timePasses(7200);
        };
        $forbidden = static function (self $test): void {
            $test->deltaQa->refuse('GET site', 403, 'FORBIDDEN');
            $test->pluginUpdated(self::YOAST, '24.1');
            $test->told();
        };
        $stopped = static function (self $test): void {
            $test->timePasses(5 * 3600);
            $test->notice();
            $test->timePasses(601);
        };
        $access = "Delta-QA refuses this site's connection";
        $tasks = 'The scheduled tasks of this site have not run for several hours';
        yield 'an update refused, then the access' => [$refused, $forbidden, $access];
        yield 'an update refused, then WP-Cron stopped' => [$refused, $stopped, $tasks];
        yield 'a check that fails, then the access refused' => [$failed, $forbidden, $access];
        yield 'a check that fails, then WP-Cron stopped' => [$failed, $stopped, $tasks];
        yield 'Delta-QA out of reach, then WP-Cron stopped' => [$outOfReach, $stopped, $tasks];
        yield 'Delta-QA out of reach, then the access refused' => [$outOfReach, $forbidden, $access];
    }

    /**
     * @param \Closure(self): void $happens
     * @param \Closure(self): void $next
     */
    #[Test]
    #[DataProvider('whatComesNext')]
    #[TestDox('$_dataName: the first hidden, the second is said, though the first still holds; both hidden, nothing is')]
    public function hiddenThenAnotherKind(\Closure $happens, \Closure $next, string $sentence): void
    {
        $this->happens('admin_init');
        $happens($this);
        $this->hides();
        self::assertSame('', $this->notice());

        $next($this);
        self::assertStringContainsString(htmlspecialchars($sentence), $this->notice());

        $this->hides();
        self::assertSame('', $this->notice());
    }

    #[Test]
    #[TestDox('a copy of the site, where its notice is hidden, says nothing of what keeps the original from being checked')]
    public function hiddenOnACopy(): void
    {
        $this->deltaQa->refuse('POST updates', 402, 'PLAN_LIMIT_REACHED', params: ['limit' => 'CHECKPOINTS']);
        $this->pluginUpdated(self::WOOCOMMERCE, '9.5');
        $this->told();
        $this->home = 'https://staging.gooddeal.example';
        $this->hides();

        self::assertSame('', $this->notice());
    }

    #[Test]
    #[TestDox('hidden on a copy, that is connected, then moves in its turn: said again')]
    public function hiddenOnACopyThatMoves(): void
    {
        $this->home = 'https://staging.gooddeal.example';
        $this->hides();
        self::assertSame('', $this->notice());

        $this->connect();
        $this->home = 'https://preview.gooddeal.example';

        self::assertStringContainsString('This site was connected to Delta-QA at another address', $this->notice());
    }

    /**
     * @return iterable<string, array{\Closure(self): void, \Closure(self): void}> what keeps the site from being checked, then what solves it
     */
    public static function whatComesBack(): iterable
    {
        $versions = ['9.5', '9.6', '9.7', '9.8'];
        $updated = static function (self $test) use (&$versions): void {
            $test->pluginUpdated(self::WOOCOMMERCE, (string) array_shift($versions));
            $test->told();
        };
        yield 'a check that fails' => [static fn (self $test) => $test->theLatestCheckFails('SCAN_NAVIGATION_TIMEOUT'), static function (self $test): void {
            $test->deltaQa->checkFinishes();
            $test->siteIsReadAgain();
        }];
        yield 'an update refused' => [static function (self $test) use ($updated): void {
            $test->deltaQa->refuse('POST updates', 402, 'PLAN_LIMIT_REACHED', params: ['limit' => 'CHECKPOINTS']);
            $updated($test);
        }, static function (self $test): void {
            $test->deltaQa->accept('POST updates');
            $test->ends('admin_post_delta_qa_verify_now');
        }];
        yield 'Delta-QA out of reach' => [static function (self $test) use ($updated): void {
            $test->deltaQa->cut('GET site');
            $updated($test);
            $test->timePasses(7200);
        }, static function (self $test): void {
            $test->deltaQa->accept('GET site');
            $test->cron(3600);
        }];
        yield 'WP-Cron stopped' => [static function (self $test): void {
            $test->timePasses(5 * 3600);
            $test->page();
            $test->timePasses(601);
        }, static fn (self $test) => $test->cron()];
        yield 'the site removed in Delta-QA' => [static function (self $test): void {
            $test->deltaQa->removeSite();
            $test->siteIsReadAgain();
        }, static function (self $test): void {
            $test->connect();
        }];
    }

    /**
     * @param \Closure(self): void $happens
     * @param \Closure(self): void $solved
     */
    #[Test]
    #[DataProvider('whatComesBack')]
    #[TestDox('hidden, solved, then back: $_dataName is said again, though no one looked meanwhile')]
    public function hiddenThenBack(\Closure $happens, \Closure $solved): void
    {
        $this->happens('admin_init');
        $happens($this);
        $this->hides();
        self::assertSame('', $this->notice());

        $solved($this);
        $happens($this);

        self::assertNotSame('', $this->notice());
        $this->hides();
        self::assertIsArray($this->options['delta_qa_hidden']);
        self::assertCount(1, (array) $this->options['delta_qa_hidden'][7], 'what is solved is forgotten');
    }

    #[Test]
    #[TestDox('the clock of the server put back by hours: WP-Cron that stays stopped is said all the same')]
    public function clockPutBack(): void
    {
        $this->happens('admin_init');
        $this->timePasses(10 * 3600);
        self::assertSame('', $this->notice(), 'this very visit starts WP-Cron');

        $this->timePasses(-6 * 3600);
        self::assertSame('', $this->notice());
        $this->timePasses(601);

        self::assertStringContainsString('The scheduled tasks of this site have not run for several hours', $this->notice());
    }

    #[Test]
    #[TestDox('hidden, WP-Cron that stays stopped is not said again, whatever is updated meanwhile')]
    public function hiddenWhileItLasts(): void
    {
        $this->happens('admin_init');
        $this->timePasses(4 * 3600);
        $this->notice();
        $this->timePasses(601);
        $this->hides();

        foreach (['9.5', '9.6'] as $version) {
            $this->timePasses(5 * 86400);
            $this->pluginUpdated(self::WOOCOMMERCE, $version);
            self::assertSame('', $this->notice());
        }
    }

    #[Test]
    #[TestDox('what the site keeps of the notices hidden is damaged: they are said')]
    public function damaged(): void
    {
        $this->theLatestCheckFails('SCAN_NAVIGATION_TIMEOUT');

        foreach (['failed', [7 => 'failed'], [7 => [['failed'], null]]] as $kept) {
            $this->options['delta_qa_hidden'] = $kept;
            $this->request();
            self::assertNotSame('', $this->notice());
        }
        $this->hides();
        self::assertSame('', $this->notice());
    }

    #[Test]
    #[TestDox('hidden from a page WordPress cannot name, the person is sent to the dashboard; who does not manage the site hides nothing')]
    public function hiddenFromNowhere(): void
    {
        self::assertSame('https://gooddeal.example/wp-admin/', $this->ends(self::HIDE, ['reason' => 'failed SCAN_NAVIGATION_TIMEOUT'])->text());

        $this->canManage = false;
        self::assertSame(403, $this->ends(self::HIDE, ['reason' => 'failed SCAN_NAVIGATION_TIMEOUT'])->status);
    }
}
