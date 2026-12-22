<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress\Tests\Unit;

use DeltaQa\WordPress\AdminPage;
use DeltaQa\WordPress\Tests\Support\PluginTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * The page of the plugin once the site is connected, and its two gestures: « Save Changes » and « Check now ».
 */
final class AdminPageUnitTest extends PluginTestCase
{
    private const SAVE = 'admin_post_' . AdminPage::AUTO_VERIFY_ACTION;

    private const CHECK = 'admin_post_' . AdminPage::VERIFY_NOW_ACTION;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connected();
    }

    #[Test]
    #[TestDox('the page names the site, links to Delta-QA, and calls nothing while it loads: the script reads the state once it is shown')]
    public function connectedSite(): void
    {
        $page = $this->page();

        self::assertStringContainsString('<p>This site is connected to Delta-QA: <b>gooddeal.example</b>. <a href="' . self::APP . '/sites?' . self::CAMPAIGN . 'see-site" target="_blank" rel="noopener">See in Delta-QA</a> | ', $page);
        self::assertStringContainsString('data-delta-qa-status aria-live="polite"', $page);
        self::assertSame([], $this->deltaQa->calls);
    }

    #[Test]
    #[TestDox('without JavaScript nothing waits for ever: the page says what it needs in place of the state it cannot read')]
    public function withoutJavaScript(): void
    {
        $page = $this->page();

        self::assertStringContainsString('<div class="notice notice-warning inline hide-if-js"><p>This page needs JavaScript to show the state of your site and to save your choices. Turn it on in your browser, then reload this page.</p></div>', $page);
        self::assertStringContainsString('<p class="delta-qa__status hide-if-no-js" data-delta-qa-status', $page);
    }

    #[Test]
    #[TestDox('« Connect with another account » opens the window again: the site is then the one of that account, the access of before is withdrawn')]
    public function anotherAccount(): void
    {
        $access = array_keys($this->deltaQa->grants);
        self::assertSame(1, preg_match('~ \| <a data-delta-qa-connect href="([^"]+)">Connect with another account</a></p>~', $this->page(), $link));
        self::assertSame('https://gooddeal.example/wp-admin/admin-post.php?action=delta_qa_connect&_wpnonce=nonce-of-delta_qa_connect', htmlspecialchars_decode($link[1]));

        $this->connect();

        self::assertCount(1, $this->deltaQa->grants);
        self::assertSame([], array_intersect($access, array_keys($this->deltaQa->grants)));
        self::assertStringContainsString('This site is connected to Delta-QA', $this->page());
    }

    #[Test]
    #[TestDox('the three boxes wait for Delta-QA, disabled, « Check now » beside them, one primary button: « Save Changes »')]
    public function settings(): void
    {
        $page = $this->page();

        self::assertStringContainsString('<fieldset data-delta-qa-boxes disabled><legend class="screen-reader-text">Check the site after updates of</legend>', $page);
        foreach (['core' => 'WordPress', 'extensions' => 'Plugins', 'theme' => 'Theme'] as $box => $label) {
            self::assertStringContainsString('name="delta_qa_auto_verify[' . $box . ']" value="1" data-delta-qa-box="' . $box . '" checked> ' . $label, $page);
        }
        self::assertStringContainsString('Including the automatic updates WordPress installs on its own.', $page);
        self::assertStringContainsString('<button type="submit" class="button" form="delta-qa-verify-now">Check now</button>', $page);
        self::assertStringContainsString('value="nonce-of-delta_qa_verify_now"', $page);
        self::assertStringContainsString('value="nonce-of-delta_qa_auto_verify"', $page);
        self::assertSame(1, substr_count($page, 'button-primary'));
        self::assertStringContainsString('<button type="submit" class="button button-primary" data-delta-qa-save disabled>Save Changes</button>', $page);
    }

    #[Test]
    #[TestDox('« Save Changes » writes the three boxes at Delta-QA, an unticked one as such, and says it once')]
    public function save(): void
    {
        $answer = $this->ends(self::SAVE, post: ['delta_qa_auto_verify' => ['core' => '1', 'theme' => '1']]);

        self::assertSame([302, self::PAGE], [$answer->status, $answer->text()]);
        self::assertSame(['core' => true, 'extensions' => false, 'theme' => true], $this->deltaQa->boxes);
        self::assertStringContainsString('<div class="notice notice-success inline"><p>Settings saved.</p></div>', $this->page());
        self::assertStringNotContainsString('Settings saved.', $this->page());
    }

    #[Test]
    #[TestDox('every box unticked: the form sends none, all three are written as unticked')]
    public function noBox(): void
    {
        $this->ends(self::SAVE);

        self::assertSame(['core' => false, 'extensions' => false, 'theme' => false], $this->deltaQa->boxes);
    }

    #[Test]
    #[TestDox('« Check now » launches a check whatever the boxes, and the state says at once that it is under way')]
    public function checkNow(): void
    {
        $this->deltaQa->boxes = ['core' => false, 'extensions' => false, 'theme' => false];

        self::assertSame(self::PAGE, $this->ends(self::CHECK)->text());

        self::assertTrue($this->deltaQa->isChecking());
        self::assertStringContainsString('<div class="notice notice-success inline"><p>Check started.</p></div>', $this->page());
        self::assertSame('under_way', $this->state()['state']);
    }

    #[Test]
    #[TestDox('« Check now » right after an update tells it: the check names it, and it is not told again')]
    public function checkNowAfterAnUpdate(): void
    {
        $this->updatePlugin(self::WOOCOMMERCE, '9.5');
        $this->updated(['action' => 'update', 'type' => 'plugin']);

        $this->ends(self::CHECK);
        $this->told();

        self::assertSame(['POST updates'], $this->sent());
        self::assertTrue($this->deltaQa->isChecking());
    }

    /**
     * @return iterable<string, array{int, string, array<string, mixed>, string}>
     */
    public static function refusals(): iterable
    {
        yield 'the checkpoints of the month' => [402, 'PLAN_LIMIT_REACHED', ['limit' => 'CHECKPOINTS'], 'This month\'s checkpoints are used up: checks resume on the 1st of next month, or as soon as you move to a higher plan.'];
        yield 'no page' => [409, 'SITE_WITHOUT_PAGE', [], 'This site has no page to check: add one in Delta-QA first.'];
        yield 'suspended' => [409, 'SITE_NOT_ACTIVE', [], 'This site is suspended or archived in Delta-QA: reactivate or restore it there first.'];
        yield 'an access withdrawn from the person' => [403, 'FORBIDDEN', [], 'Delta-QA refuses this site\'s connection: the person who connected it may have left the workspace, or lost their role in it.'];
        yield 'restarting' => [503, 'SERVER_STARTING', [], 'Delta-QA could not be reached. Your site is not affected: try again in a few minutes.'];
        yield 'an error' => [500, 'INTERNAL_ERROR', [], 'Delta-QA answered with an error (INTERNAL_ERROR). If you need help, write to support@delta-qa.com with this reference: T-INTERNAL_ERROR. Your site is not affected: try again in a few minutes.'];
    }

    /**
     * @param array<string, mixed> $params
     */
    #[Test]
    #[DataProvider('refusals')]
    #[TestDox('« Check now » refused: « $sentence »')]
    public function checkRefused(int $status, string $code, array $params, string $sentence): void
    {
        $this->deltaQa->refuse('POST verifications', $status, $code, params: $params);
        $this->ends(self::CHECK);

        self::assertStringContainsString('<div class="notice notice-error inline"><p>' . htmlspecialchars($sentence) . '</p></div>', $this->page());
    }

    #[Test]
    #[TestDox('the site removed in Delta-QA: the page says it once, in one notice, and offers to connect it again')]
    public function removed(): void
    {
        $this->deltaQa->removeSite();
        $this->ends(self::CHECK);

        $page = $this->page();
        self::assertSame(1, substr_count($page, 'This site was removed from Delta-QA, so it is no longer checked. Choose &quot;Connect to Delta-QA&quot; to add it back.'));
        self::assertStringContainsString('data-delta-qa-connect', $page);
        self::assertStringNotContainsString('data-delta-qa-boxes', $page);
        self::assertSame([], $this->deltaQa->grants, 'an access that opens nothing any more is withdrawn');
    }

    #[Test]
    #[TestDox('« Check now » and « Save Changes » of a page left open, once the site is no longer connected: said, never a blank page')]
    public function pageLeftOpen(): void
    {
        $this->deltaQa->removeSite();
        $this->ends(self::CHECK);
        $this->page();

        foreach ([self::CHECK, self::SAVE] as $gesture) {
            $this->ends($gesture);
            self::assertStringContainsString('This site is not connected to Delta-QA yet. Choose &quot;Connect to Delta-QA&quot; first.', $this->page());
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function gestures(): iterable
    {
        foreach (['admin_post_delta_qa_connect', self::SAVE, self::CHECK, 'admin_post_delta_qa_hide_notice', 'wp_ajax_delta_qa_status', 'wp_ajax_delta_qa_photo'] as $gesture) {
            yield $gesture => [$gesture];
        }
    }

    #[Test]
    #[DataProvider('gestures')]
    #[TestDox('$gesture, sent by another site in the name of the administrator: refused, nothing is done')]
    public function forged(string $gesture): void
    {
        $this->forged = true;
        $before = $this->options;

        self::assertSame(403, $this->ends($gesture)->status);
        self::assertSame([], $this->deltaQa->calls);
        self::assertSame($before, $this->options);
    }

    #[Test]
    #[TestDox('only an administrator sees the page, saves and checks')]
    public function administratorsOnly(): void
    {
        $this->canManage = false;

        self::assertSame('', $this->page());
        self::assertSame([403, 403], [$this->ends(self::SAVE)->status, $this->ends(self::CHECK)->status]);
        self::assertSame([], $this->deltaQa->calls);
    }
}
