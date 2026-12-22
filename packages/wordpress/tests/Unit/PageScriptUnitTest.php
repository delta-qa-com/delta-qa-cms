<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress\Tests\Unit;

use Brain\Monkey\Functions;
use DeltaQa\WordPress\PageScript;
use DeltaQa\WordPress\Tests\Support\PluginTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * What the page of the plugin learns once it is shown: the state of the site at Delta-QA, the photo of its home page.
 */
final class PageScriptUnitTest extends PluginTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->connect();
        $this->deltaQa->calls = [];
    }

    /**
     * @param array<array-key, mixed> $state
     */
    private static function assertLinksTo(string $address, string $content, string $label, array $state): void
    {
        self::assertIsString($state['link']);
        self::assertMatchesRegularExpression('~^' . self::APP . $address . '\?' . self::CAMPAIGN . $content . '$~', $state['link']);
        self::assertSame($label, $state['linkLabel']);
    }

    #[Test]
    #[TestDox('a check under way: said, read again until it is over; neither link nor photo before the first result')]
    public function underWay(): void
    {
        self::assertSame([
            'state' => 'under_way',
            'autoVerify' => ['core' => true, 'extensions' => true, 'theme' => true],
            'message' => 'Delta-QA is taking screenshots of your pages… It takes a few minutes, and you can leave this page.',
        ], $this->state());
    }

    #[Test]
    #[TestDox('nothing changed: nothing to review, the date of the check in the format of the site, a link to it, the photo of the home page')]
    public function nothingToReview(): void
    {
        $this->deltaQa->checkFinishes();
        $state = $this->state();

        self::assertSame('nothing_to_review', $state['state']);
        self::assertIsString($state['message']);
        self::assertMatchesRegularExpression('/^Nothing to review\. The next check compares your pages again\. Latest check: \d{4}-\d\d-\d\d \d\d:\d\d\.$/', $state['message']);
        self::assertLinksTo('/comparisons/[\w-]+', 'see-verification', 'See the latest check', $state);
        self::assertIsString($state['photo']);
        self::assertMatchesRegularExpression('~^https://gooddeal\.example/wp-admin/admin-ajax\.php\?action=delta_qa_photo&check=[\w-]+&_wpnonce=nonce-of-delta_qa_photo$~', $state['photo']);
        self::assertSame('The latest screenshot of your home page', $state['photoLabel']);
    }

    #[Test]
    #[TestDox('pages changed: how many wait for a review, and the link to review them')]
    public function toReview(): void
    {
        $this->deltaQa->checkFinishes(1);
        $one = $this->state();
        self::assertSame('to_review', $one['state']);
        self::assertIsString($one['message']);
        self::assertStringStartsWith('1 page changed at the latest check and waits for your review. Latest check: ', $one['message']);
        self::assertLinksTo('/comparisons/[\w-]+', 'see-verification', 'Review the changes', $one);

        $this->ends('admin_post_delta_qa_verify_now');
        $this->deltaQa->checkFinishes(2);
        $two = $this->state();
        self::assertIsString($two['message']);
        self::assertStringStartsWith('2 pages changed at the latest check and wait for your review. ', $two['message']);
    }

    #[Test]
    #[TestDox('the latest check failed: said with its reason, though an earlier one succeeded; the latest photo stays')]
    public function failed(): void
    {
        $this->deltaQa->checkFinishes();
        $this->state();
        $this->ends('admin_post_delta_qa_verify_now');
        self::assertSame('under_way', $this->state()['state']);
        $this->deltaQa->checkFails('SCAN_BOT_DETECTED');

        $state = $this->state();

        self::assertSame('failed', $state['state']);
        self::assertSame('Delta-QA could not finish the latest check of your site. Your site refused Delta-QA (bot protection: captcha, Cloudflare, AWS…). Delta-QA does not bypass it: disable it for Delta-QA. Choose "Check now" to run it again.', $state['message']);
        self::assertLinksTo('/sites', 'see-failed-verification', 'See in Delta-QA', $state);
        self::assertArrayHasKey('photo', $state);
    }

    #[Test]
    #[TestDox('« Check now » shows the check under way, never the result of the one before')]
    public function neverTheOldResult(): void
    {
        $this->deltaQa->checkFinishes(1);
        self::assertSame('to_review', $this->state()['state']);

        $this->ends('admin_post_delta_qa_verify_now');

        self::assertSame('under_way', $this->state()['state']);
        $this->deltaQa->checkFinishes();
        self::assertSame('nothing_to_review', $this->state()['state']);
    }

    #[Test]
    #[TestDox('no check has finished yet and none is awaited: the page says how to take the first screenshots')]
    public function neverChecked(): void
    {
        unset($this->options['delta_qa_launch']);
        $this->request();

        $state = $this->state();

        self::assertSame('never_checked', $state['state']);
        self::assertSame('This site has not been checked yet. Choose "Check now" to take its first screenshots.', $state['message']);
        self::assertArrayNotHasKey('photo', $state);
    }

    #[Test]
    #[TestDox('the boxes are those Delta-QA keeps')]
    public function boxes(): void
    {
        $this->deltaQa->boxes = ['core' => true, 'extensions' => false, 'theme' => true];

        self::assertSame(['core' => true, 'extensions' => false, 'theme' => true], $this->state()['autoVerify']);
    }

    /**
     * @return iterable<string, array{int, string, array<string, string|bool>}>
     */
    public static function unread(): iterable
    {
        yield 'restarting' => [503, 'SERVER_STARTING', ['message' => 'Delta-QA could not be reached. Your site is not affected: try again in a few minutes.', 'unlinked' => false]];
        yield 'the role of the person withdrawn' => [403, 'FORBIDDEN', [
            'message' => 'Delta-QA refuses this site\'s connection: the person who connected it may have left the workspace, or lost their role in it.',
            'unlinked' => false,
            'link' => 'https://gooddeal.example/wp-admin/admin-post.php?action=delta_qa_connect&_wpnonce=nonce-of-delta_qa_connect',
            'linkLabel' => 'Connect to Delta-QA',
            'connects' => true,
        ]];
    }

    /**
     * @param array<string, string|bool> $said
     */
    #[Test]
    #[DataProvider('unread')]
    #[TestDox('the state cannot be read ($code): a sentence, and what to do')]
    public function stateUnread(int $status, string $code, array $said): void
    {
        $this->deltaQa->refuse('GET site', $status, $code);

        $answer = $this->ends('wp_ajax_' . PageScript::STATUS_ACTION)->json();

        self::assertSame(['success' => false, 'data' => $said], $answer);
    }

    #[Test]
    #[TestDox('the site no longer connected: the script loads the page again, which says why')]
    public function unlinked(): void
    {
        $this->deltaQa->removeSite();

        self::assertTrue($this->state()['unlinked']);
        self::assertStringContainsString('This site was removed from Delta-QA', $this->page());
    }

    #[Test]
    #[TestDox('the photo of the home page comes through this admin, kept by the browser: its address names the check')]
    public function homePhoto(): void
    {
        $this->deltaQa->checkFinishes();
        $before = $this->state()['photo'];

        self::assertSame(['status' => 200, 'type' => 'image/jpeg', 'cache' => 'private, max-age=604800', 'body' => 'photo of https://gooddeal.example/'], $this->photo());

        $this->ends('admin_post_delta_qa_verify_now');
        $this->deltaQa->checkFinishes();
        self::assertNotSame($before, $this->state()['photo'], 'another check, another photo');
    }

    #[Test]
    #[TestDox('no photo: a sentence says why, and the browser does not keep it')]
    public function noPhoto(): void
    {
        self::assertSame(['status' => 404, 'type' => 'text/plain; charset=utf-8', 'cache' => 'no-store', 'body' => 'No screenshot of your home page yet.'], $this->photo());

        $this->deltaQa->cut('GET photo');
        self::assertSame(['status' => 502, 'type' => 'text/plain; charset=utf-8', 'cache' => 'no-store', 'body' => 'Delta-QA could not be reached. Your site is not affected: try again in a few minutes.'], $this->photo());
    }

    #[Test]
    #[TestDox('only an administrator learns the state of the site or sees its photo')]
    public function administratorsOnly(): void
    {
        $this->canManage = false;

        self::assertSame(403, $this->ends('wp_ajax_' . PageScript::STATUS_ACTION)->status);
        self::assertSame(403, $this->ends('wp_ajax_' . PageScript::PHOTO_ACTION)->status);
        self::assertSame([], $this->deltaQa->calls);
    }

    #[Test]
    #[TestDox('the script is loaded on the page of the plugin only, with its sentences in the language of the person')]
    public function enqueued(): void
    {
        /** @var \ArrayObject<int, string> $loaded */
        $loaded = new \ArrayObject();
        Functions\when('is_admin_bar_showing')->justReturn(false);
        Functions\when('plugin_dir_url')->justReturn('https://gooddeal.example/wp-content/plugins/delta-qa/');
        Functions\when('wp_enqueue_style')->alias(static fn (string $handle, string $address) => $loaded->append($address));
        Functions\when('wp_enqueue_script')->alias(static fn (string $handle, string $address) => $loaded->append($address));
        $settings = [];
        Functions\when('wp_localize_script')->alias(static function (string $handle, string $name, array $given) use (&$settings): bool {
            self::assertSame('deltaQaAdmin', $name);
            $settings = $given;

            return true;
        });

        $this->happens('admin_enqueue_scripts', 'plugins.php');
        self::assertSame([], $loaded->getArrayCopy());

        $this->happens('admin_enqueue_scripts', 'toplevel_page_delta-qa');
        self::assertSame(['https://gooddeal.example/wp-content/plugins/delta-qa/assets/admin.css', 'https://gooddeal.example/wp-content/plugins/delta-qa/assets/admin.js'], $loaded->getArrayCopy());
        self::assertSame([
            'ajaxUrl' => 'https://gooddeal.example/wp-admin/admin-ajax.php',
            'statusAction' => 'delta_qa_status',
            'statusNonce' => 'nonce-of-delta_qa_status',
            'unread' => 'The state of your site could not be read. Reload this page.',
            'boxes' => ['core' => 'WordPress', 'extensions' => 'Plugins', 'theme' => 'Theme'],
            'autoVerifyOn' => 'Your site is checked after updates of: %s.',
            'autoVerifyOff' => 'Automatic checks are off. You can still use "Check now".',
        ], $settings);
    }
}
