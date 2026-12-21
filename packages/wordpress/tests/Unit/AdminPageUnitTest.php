<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress\Tests\Unit;

use Brain\Monkey\Functions;
use DeltaQa\WordPress\AdminPage;
use DeltaQa\WordPress\Linking;
use DeltaQa\WordPress\Messages;
use DeltaQa\WordPress\NoAuthorizationUnderWayException;
use DeltaQa\WordPress\OptionConnectionStore;
use DeltaQa\WordPress\PendingJudgement;
use DeltaQa\WordPress\Tests\Support\FakeTransport;
use DeltaQa\WordPress\Tests\Support\WordPressTestCase;
use DeltaQa\WordPress\UpdateDelivery;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Campaign;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Endpoint;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Model\Cms;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Exception\ApiException;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Exception\OAuthErrorException;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Exception\TransportException;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\OAuth\Connection;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * The page of the plugin, as the person reads it.
 */
final class AdminPageUnitTest extends WordPressTestCase
{
    private const APP = 'https://app.delta-qa.test';

    private AdminPage $page;

    protected function setUp(): void
    {
        parent::setUp();
        Functions\when('current_user_can')->justReturn(true);
        Functions\when('get_current_user_id')->justReturn(7);
        Functions\when('wp_nonce_url')->alias(static fn (string $url, string $action): string => $url . '&_wpnonce=nonce-of-' . $action);
        $linking = new Linking(Endpoint::forApp(self::APP), new FakeTransport(), new OptionConnectionStore());
        $this->page = new AdminPage($linking, new PendingJudgement($linking, Campaign::inAdmin(Cms::Wordpress, self::APP), $this->errorLog()), self::APP, Campaign::inAdmin(Cms::Wordpress, self::APP), '/plugins/delta-qa/delta-qa.php', '0.1.0');
    }

    private function rendered(): string
    {
        ob_start();
        $this->page->render();

        return (string) ob_get_clean();
    }

    #[Test]
    #[TestDox('before the site is linked: one gesture, « Connect to Delta-QA », and no key to copy')]
    public function oneGesture(): void
    {
        $page = $this->rendered();

        self::assertStringContainsString('Connect this site to Delta-QA', $page);
        self::assertStringContainsString('A window opens: sign in, or create your free account. No key to copy.', $page);
        self::assertStringContainsString('data-delta-qa-connect href="https://shop.example/wp-admin/admin-post.php?action=delta_qa_connect&_wpnonce=nonce-of-delta_qa_connect"', $page);
        self::assertStringContainsString('Connect to Delta-QA', $page);
        self::assertSame(1, substr_count($page, 'button-primary'));
    }

    #[Test]
    #[TestDox('a site in plain http says it, and offers no window that would end on a refusal')]
    public function plainHttp(): void
    {
        $this->home = 'http://shop.example';

        $page = $this->rendered();

        self::assertStringContainsString('Delta-QA can connect a site only when its admin opens in HTTPS, at an address that starts with https://. Ask your host to turn on HTTPS, then come back to this page.', $page);
        self::assertStringNotContainsString('data-delta-qa-connect', $page);
    }

    #[Test]
    #[TestDox('linked: the page names the site, links to Delta-QA, and reads the state of its first verification once shown')]
    public function linked(): void
    {
        $this->options[Linking::SITE_OPTION] = ['id' => 'site-1', 'url' => 'https://shop.example/', 'api' => self::APP . '/api/cms/v1'];

        $page = $this->rendered();

        self::assertStringContainsString('This site is connected to Delta-QA: <b>shop.example</b>.', $page);
        self::assertStringContainsString('href="https://app.delta-qa.test/sites"', $page);
        self::assertStringContainsString('data-delta-qa-status', $page);
        self::assertStringNotContainsString('data-delta-qa-connect', $page);
    }

    #[Test]
    #[TestDox('a failure kept for this person is said once, on the page that stays — never on the page the window comes back to')]
    public function noticeOnce(): void
    {
        $this->transients['delta_qa_notice_7'] = ['type' => 'error', 'message' => 'You cancelled the connection: nothing changed. Choose "Connect to Delta-QA" when you are ready.'];
        $_GET['delta-qa-done'] = '1';
        try {
            self::assertStringNotContainsString('cancelled', $this->rendered());
        } finally {
            unset($_GET['delta-qa-done']);
        }

        self::assertStringContainsString('You cancelled the connection: nothing changed. Choose &quot;Connect to Delta-QA&quot; when you are ready.', $this->rendered());
        self::assertStringNotContainsString('cancelled', $this->rendered());
    }

    #[Test]
    #[TestDox('each failure says its cause in a sentence; a refusal of Delta-QA gives its reference for support; an unknown failure is never hidden')]
    public function messages(): void
    {
        self::assertSame('You cancelled the connection: nothing changed. Choose "Connect to Delta-QA" when you are ready.', Messages::of(new OAuthErrorException('access_denied', null)));
        self::assertSame('The connection took too long, or was opened twice. Choose "Connect to Delta-QA" again, and finish in the window within 15 minutes.', Messages::of(new NoAuthorizationUnderWayException('x')));
        self::assertSame('Delta-QA could not be reached. Your site is not affected: try again in a few minutes.', Messages::of(new TransportException('x')));
        self::assertSame(
            'Delta-QA: The offer allows 15 sites. If you need help, write to support@delta-qa.com with this reference: T-1',
            Messages::of(ApiException::of(402, 'PLAN_LIMIT_REACHED', 'The offer allows 15 sites.', [], 'T-1', null)),
        );
        $this->expectException(\LogicException::class);
        Messages::of(new \LogicException('a bug'));
    }

    /**
     * @return array{AdminPage, FakeTransport} the page of a site linked to Delta-QA, and Delta-QA simulated
     */
    private function linkedPage(): array
    {
        $this->options[Linking::SITE_OPTION] = ['id' => 'site-1', 'url' => 'https://shop.example/', 'api' => self::APP . '/api/cms/v1'];
        (new OptionConnectionStore())->save(new Connection('client-1', 'dqo_access', 'dqr_refresh', new \DateTimeImmutable('+1 hour')));
        $delta = new FakeTransport();
        $linking = new Linking(Endpoint::forApp(self::APP), $delta, new OptionConnectionStore());

        return [new AdminPage($linking, new PendingJudgement($linking, Campaign::inAdmin(Cms::Wordpress, self::APP), $this->errorLog()), self::APP, Campaign::inAdmin(Cms::Wordpress, self::APP), '/plugins/delta-qa/delta-qa.php', '0.1.0'), $delta];
    }

    #[Test]
    #[TestDox('the photo of the home page is read by the server of this site, kept a minute, and the access to Delta-QA never leaves it')]
    public function photo(): void
    {
        [$page, $delta] = $this->linkedPage();
        $delta->answerRaw(200, ['Content-Type' => 'image/jpeg'], "\xFF\xD8 jpeg");

        $first = $page->photoResponse();
        $again = $page->photoResponse();

        self::assertSame(['status' => 200, 'type' => 'image/jpeg', 'body' => "\xFF\xD8 jpeg"], $first);
        self::assertSame($first, $again);
        self::assertSame(['GET https://app.delta-qa.test/api/cms/v1/sites/site-1/photo?url=https%3A%2F%2Fshop.example%2F'], $delta->calls());
        self::assertStringNotContainsString('dqo_access', implode('', $first));
    }

    #[Test]
    #[TestDox('no photo yet: a 404 that says it in a sentence')]
    public function noPhotoYet(): void
    {
        [$page, $delta] = $this->linkedPage();
        $delta->answer(404, ['code' => 'SITE_PHOTO_NOT_FOUND', 'message' => 'No verification has taken a photo of this page yet.', 'params' => ['url' => 'https://shop.example/'], 'ticket' => 'T-9']);

        self::assertSame(['status' => 404, 'type' => 'text/plain; charset=utf-8', 'body' => 'No screenshot of your home page yet.'], $page->photoResponse());
        self::assertArrayNotHasKey('delta_qa_photo', $this->transients);
    }

    #[Test]
    #[TestDox('Delta-QA out of reach: a 502 that says it in a sentence')]
    public function photoUnreachable(): void
    {
        [$page, $delta] = $this->linkedPage();
        $delta->answer(503, ['code' => 'UNAVAILABLE', 'message' => 'Delta-QA is restarting.', 'params' => [], 'ticket' => 'T-3']);

        $response = $page->photoResponse();

        self::assertSame(502, $response['status']);
        self::assertStringContainsString('T-3', $response['body']);
    }

    #[Test]
    #[TestDox('an image of another type than a JPEG is never served from this admin: it could carry a script')]
    public function notAJpeg(): void
    {
        [$page, $delta] = $this->linkedPage();
        $delta->answerRaw(200, ['Content-Type' => 'image/svg+xml'], '<svg onload="alert(1)"/>');

        $this->expectException(\UnexpectedValueException::class);
        $page->photoResponse();
    }

    #[Test]
    #[TestDox('linked: the three boxes, ticked and waiting for Delta-QA, « Check now » beside them, one primary button')]
    public function settings(): void
    {
        $this->options[Linking::SITE_OPTION] = ['id' => 'site-1', 'url' => 'https://shop.example/', 'api' => self::APP . '/api/cms/v1'];

        $page = $this->rendered();

        self::assertStringContainsString('Check the site after updates of', $page);
        foreach (['core' => 'WordPress', 'extensions' => 'Plugins', 'theme' => 'Theme'] as $box => $label) {
            self::assertStringContainsString('name="delta_qa_auto_verify[' . $box . ']" value="1" data-delta-qa-box="' . $box . '" checked> ' . $label, $page);
        }
        self::assertStringContainsString('<fieldset data-delta-qa-boxes disabled>', $page);
        self::assertStringContainsString('Including the automatic updates WordPress installs on its own.', $page);
        self::assertStringContainsString('<button type="submit" class="button" form="delta-qa-verify-now">Check now</button>', $page);
        self::assertStringContainsString('value="nonce-of-delta_qa_verify_now"', $page);
        self::assertStringContainsString('value="nonce-of-delta_qa_auto_verify"', $page);
        self::assertSame(1, substr_count($page, 'button-primary'));
    }

    #[Test]
    #[TestDox('« Save Changes » writes the three boxes at Delta-QA, an unticked one as false; « Check now » verifies this site')]
    public function saveAndVerifyNow(): void
    {
        [$page, $delta] = $this->linkedPage();
        $this->options[UpdateDelivery::FAILURE_OPTION] = 'Your site was not checked after the update WooCommerce 9.5 → 9.5.1.';
        $delta->answer(204)->answer(202, ['id' => 'launch-1']);

        self::assertSame(['type' => 'success', 'message' => 'Settings saved.'], $page->savedAutoVerify(['core', 'theme']));
        self::assertSame('success', $page->verifiedNow()['type']);

        self::assertSame([
            'PUT https://app.delta-qa.test/api/cms/v1/sites/site-1/auto-verify',
            'POST https://app.delta-qa.test/api/cms/v1/sites/site-1/verifications',
        ], $delta->calls());
        self::assertSame(['core' => true, 'extensions' => false, 'theme' => true], $delta->json(0));
        self::assertNull(UpdateDelivery::failure());
    }

    #[Test]
    #[TestDox('an update not said to Delta-QA is said on the page of the plugin')]
    public function failureSaid(): void
    {
        $this->options[Linking::SITE_OPTION] = ['id' => 'site-1', 'url' => 'https://shop.example/', 'api' => self::APP . '/api/cms/v1'];
        $this->options[UpdateDelivery::FAILURE_OPTION] = 'Your site was not checked after the update WooCommerce 9.5 → 9.5.1.';

        self::assertStringContainsString('<div class="notice notice-error inline"><p>Your site was not checked after the update WooCommerce 9.5 → 9.5.1.</p></div>', $this->rendered());
    }

    #[Test]
    #[TestDox('the site deleted in Delta-QA: the page says it is no longer linked and offers to connect again; the connection is kept')]
    public function deletedInDeltaQa(): void
    {
        [$page, $delta] = $this->linkedPage();
        $delta->answer(404, ['code' => 'SITE_NOT_FOUND', 'message' => 'No such site.', 'params' => ['siteId' => 'site-1'], 'ticket' => 'T-4']);

        $answer = $page->verifiedNow();
        ob_start();
        $page->render();
        $rendered = (string) ob_get_clean();

        self::assertSame('This site was removed from Delta-QA, so it is no longer checked. Choose "Connect to Delta-QA" to add it back.', $answer['message']);
        self::assertStringContainsString('notice-warning inline"><p>This site was removed from Delta-QA', $rendered);
        self::assertStringContainsString('data-delta-qa-connect', $rendered);
        self::assertStringNotContainsString('data-delta-qa-boxes', $rendered);
        self::assertArrayHasKey(OptionConnectionStore::OPTION, $this->options);
    }
}
