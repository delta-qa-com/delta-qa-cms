<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress\Tests\Unit;

use DeltaQa\WordPress\Linking;
use DeltaQa\WordPress\NoAuthorizationUnderWayException;
use DeltaQa\WordPress\OptionConnectionStore;
use DeltaQa\WordPress\ReturnAddressRefusedException;
use DeltaQa\WordPress\Tests\Support\FakeTransport;
use DeltaQa\WordPress\Tests\Support\WordPressTestCase;
use DeltaQa\WordPress\UnnamedTimezoneException;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Endpoint;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Exception\OAuthErrorException;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Exception\PlanLimitReachedException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * The connection in one window, against Delta-QA simulated: the requests the plugin sends, what it keeps.
 */
final class LinkingUnitTest extends WordPressTestCase
{
    private const APP = 'https://app.delta-qa.test';

    private const RETURN = 'https://shop.example/wp-admin/admin.php?page=delta-qa';

    private FakeTransport $delta;

    private Linking $linking;

    protected function setUp(): void
    {
        parent::setUp();
        $this->delta = new FakeTransport();
        $this->linking = new Linking(Endpoint::forApp(self::APP), $this->delta, new OptionConnectionStore());
    }

    private function answerTheServer(): void
    {
        $this->delta->answer(200, [
            'issuer' => self::APP,
            'authorization_endpoint' => self::APP . '/api/oauth/authorize',
            'token_endpoint' => self::APP . '/api/oauth/token',
            'registration_endpoint' => self::APP . '/api/oauth/register',
            'revocation_endpoint' => self::APP . '/api/oauth/revoke',
            'code_challenge_methods_supported' => ['S256'],
            'authorization_response_iss_parameter_supported' => true,
        ]);
    }

    private function answerTheToken(): void
    {
        $this->delta->answer(200, [
            'access_token' => 'dqo_access-of-the-test',
            'refresh_token' => 'dqr_refresh-of-the-test',
            'token_type' => 'Bearer',
            'expires_in' => 900,
        ]);
    }

    /**
     * @return array<string, string> the query of the authorization URL
     */
    private function started(): array
    {
        $this->answerTheServer();
        $this->delta->answer(201, ['client_id' => 'client-1']);
        $url = $this->linking->start(7);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        self::assertStringStartsWith(self::APP . '/api/oauth/authorize?', $url);

        /** @var array<string, string> $query */
        return $query;
    }

    #[Test]
    #[TestDox('« Connect to Delta-QA » registers the site once, and opens the window for the CMS API, back to the page of the plugin')]
    public function startsTheWindow(): void
    {
        $query = $this->started();

        self::assertSame(['GET ' . self::APP . '/.well-known/oauth-authorization-server', 'POST ' . self::APP . '/api/oauth/register'], $this->delta->calls());
        self::assertSame(['https://shop.example/wp-admin/admin.php?page=delta-qa'], $this->delta->json(1)['redirect_uris']);
        self::assertSame("Bougies d'ici & d'ailleurs", $this->delta->json(1)['client_name']);
        self::assertSame(self::APP . '/api/cms/v1', $query['resource']);
        self::assertSame(self::RETURN, $query['redirect_uri']);
        self::assertSame('client-1', $query['client_id']);
        self::assertSame('S256', $query['code_challenge_method']);
        self::assertIsString($this->transients['delta_qa_pending_7']);
        self::assertStringNotContainsString('client-1', $this->transients['delta_qa_pending_7'], 'the authorization under way is kept sealed');
    }

    #[Test]
    #[TestDox('the return creates the site, lists one page of each type and verifies it: no key copied')]
    public function createsTheSite(): void
    {
        $this->postTypes = ['post' => ['label' => 'Post', 'entries' => [12]]];
        $query = $this->started();
        $this->answerTheToken();
        $this->delta->answer(201, ['id' => 'site-1']);
        $this->delta->answer(204);
        $this->delta->answer(202, ['id' => 'job-1']);

        $this->linking->complete(7, ['code' => 'the-code', 'state' => $query['state'], 'iss' => self::APP]);

        self::assertSame([
            'POST ' . self::APP . '/api/oauth/token',
            'POST ' . self::APP . '/api/cms/v1/sites',
            'PUT ' . self::APP . '/api/cms/v1/sites/site-1/pages',
            'POST ' . self::APP . '/api/cms/v1/sites/site-1/verifications',
        ], array_slice($this->delta->calls(), 2));
        self::assertSame(self::APP . '/api/cms/v1', $this->delta->form(2)['resource']);
        self::assertSame([
            'url' => 'https://shop.example/',
            'name' => "Bougies d'ici & d'ailleurs",
            'cms' => 'WORDPRESS',
            'cmsVersion' => '6.9',
            'language' => 'fr-FR',
            'timezone' => 'Europe/Paris',
        ], $this->delta->json(3));
        self::assertSame('Bearer dqo_access-of-the-test', $this->delta->requests[3]->headers['Authorization']);
        self::assertSame([
            ['url' => 'https://shop.example/', 'origin' => 'EXTENSION', 'pageType' => 'Home page'],
            ['url' => 'https://shop.example/?p=12', 'origin' => 'EXTENSION', 'pageType' => 'Blog post'],
        ], $this->delta->json(4));
        self::assertSame(['id' => 'site-1', 'url' => 'https://shop.example/'], $this->linking->linkedSite());
        self::assertArrayNotHasKey('delta_qa_pending_7', $this->transients, 'the return is read once');
    }

    #[Test]
    #[TestDox('the tokens are kept sealed, in an option WordPress does not load with every page')]
    public function tokensSealed(): void
    {
        $query = $this->started();
        $this->answerTheToken();
        $this->delta->answer(201, ['id' => 'site-1'])->answer(204)->answer(202, ['id' => 'job-1']);

        $this->linking->complete(7, ['code' => 'the-code', 'state' => $query['state'], 'iss' => self::APP]);

        $stored = $this->options[OptionConnectionStore::OPTION];
        self::assertIsString($stored);
        self::assertStringNotContainsString('dqo_access', $stored);
        self::assertStringNotContainsString('dqr_refresh', $stored);
        self::assertFalse($this->autoloaded[OptionConnectionStore::OPTION]);
        self::assertSame('dqo_access-of-the-test', (new OptionConnectionStore())->load()?->accessToken);
    }

    #[Test]
    #[TestDox('the plugin installed again finds its site (200) with its pages: they are kept as they are — added or removed by the person —, nothing is verified')]
    public function installedAgain(): void
    {
        $query = $this->started();
        $this->answerTheToken();
        $this->delta->answer(200, ['id' => 'site-1']);
        $this->delta->answer(200, [['url' => 'https://shop.example/contact', 'origin' => 'PERSON', 'addedAt' => '2026-12-20T10:00:00Z']]);

        $this->linking->complete(7, ['code' => 'the-code', 'state' => $query['state'], 'iss' => self::APP]);

        self::assertSame('GET ' . self::APP . '/api/cms/v1/sites/site-1/pages', $this->delta->calls()[4]);
        self::assertCount(5, $this->delta->requests, 'no list written, no verification');
        self::assertSame(['id' => 'site-1', 'url' => 'https://shop.example/'], $this->linking->linkedSite());
    }

    #[Test]
    #[TestDox('a site found again without page — its first list never arrived — receives its pages and is verified')]
    public function foundWithoutPage(): void
    {
        $query = $this->started();
        $this->answerTheToken();
        $this->delta->answer(200, ['id' => 'site-1'])->answer(200, [])->answer(204)->answer(202, ['id' => 'job-1']);

        $this->linking->complete(7, ['code' => 'the-code', 'state' => $query['state'], 'iss' => self::APP]);

        self::assertSame([
            'GET ' . self::APP . '/api/cms/v1/sites/site-1/pages',
            'PUT ' . self::APP . '/api/cms/v1/sites/site-1/pages',
            'POST ' . self::APP . '/api/cms/v1/sites/site-1/verifications',
        ], array_slice($this->delta->calls(), 4));
    }

    #[Test]
    #[TestDox('a client already used for this return address is not registered again')]
    public function reusesTheClient(): void
    {
        $this->options[Linking::CLIENT_OPTION] = ['clientId' => 'client-0', 'redirectUri' => self::RETURN, 'api' => self::APP . '/api/cms/v1'];
        $this->answerTheServer();

        $url = $this->linking->start(7);

        self::assertCount(1, $this->delta->requests);
        self::assertStringContainsString('client_id=client-0', $url);
    }

    #[Test]
    #[TestDox('a site in plain http is refused before the window opens: nothing is sent')]
    public function plainHttpRefused(): void
    {
        $this->home = 'http://shop.example';

        $this->expectException(ReturnAddressRefusedException::class);
        try {
            $this->linking->start(7);
        } finally {
            self::assertSame([], $this->delta->requests);
        }
    }

    #[Test]
    #[TestDox('a site under development, in http on this computer, opens the window: Delta-QA accepts the loopback')]
    public function loopbackAccepted(): void
    {
        $this->home = 'http://localhost:8080';
        $this->answerTheServer();
        $this->delta->answer(201, ['client_id' => 'client-1']);

        self::assertStringStartsWith(self::APP, $this->linking->start(7));
    }

    #[Test]
    #[TestDox('the person cancels in the window: nothing is kept, nothing is created')]
    public function cancelled(): void
    {
        $query = $this->started();

        try {
            $this->linking->complete(7, ['error' => 'access_denied', 'state' => $query['state']]);
            self::fail('a cancelled window is a failure');
        } catch (OAuthErrorException $refused) {
            self::assertSame('access_denied', $refused->error);
        }
        self::assertArrayNotHasKey(OptionConnectionStore::OPTION, $this->options);
        self::assertNull($this->linking->linkedSite());
    }

    #[Test]
    #[TestDox('a return no one started — or a second one — is refused, nothing sent')]
    public function noAuthorizationUnderWay(): void
    {
        $this->expectException(NoAuthorizationUnderWayException::class);

        $this->linking->complete(7, ['code' => 'the-code', 'state' => 'forged']);
    }

    #[Test]
    #[TestDox('beyond the offer, the refusal of Delta-QA comes back named, the site not linked')]
    public function planLimit(): void
    {
        $query = $this->started();
        $this->answerTheToken();
        $this->delta->answer(402, ['code' => 'PLAN_LIMIT_REACHED', 'message' => 'The offer allows 15 sites.', 'params' => ['limit' => 'scenarios'], 'ticket' => 'T-1']);

        $this->expectException(PlanLimitReachedException::class);
        try {
            $this->linking->complete(7, ['code' => 'the-code', 'state' => $query['state'], 'iss' => self::APP]);
        } finally {
            self::assertNull($this->linking->linkedSite());
        }
    }

    #[Test]
    #[TestDox('a time zone set to an offset no zone keeps all year is refused before the site is created')]
    public function timezones(): void
    {
        $query = $this->started();
        $this->answerTheToken();
        $this->timezone = '+10:30';

        $this->expectException(UnnamedTimezoneException::class);
        try {
            $this->linking->complete(7, ['code' => 'the-code', 'state' => $query['state'], 'iss' => self::APP]);
        } finally {
            self::assertCount(3, $this->delta->requests, 'no site is created');
        }
    }
}
