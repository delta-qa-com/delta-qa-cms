<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress\Tests\Unit;

use DeltaQa\WordPress\AdminPage;
use DeltaQa\WordPress\Tests\Support\PluginTestCase;
use DeltaQa\WordPress\Tests\Support\Time;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * « Connect to Delta-QA »: one gesture, one window, no key to copy.
 */
final class ConnectUnitTest extends PluginTestCase
{
    private const CONNECT = 'admin_post_' . AdminPage::CONNECT_ACTION;

    /**
     * @return array<array-key, mixed> the query of the address the window opens at Delta-QA
     */
    private function window(): array
    {
        $address = $this->ends(self::CONNECT)->text();
        self::assertStringStartsWith(self::APP . '/api/oauth/authorize?', $address);
        parse_str((string) parse_url($address, PHP_URL_QUERY), $query);

        return $query;
    }

    private function assertSays(string $sentence): void
    {
        self::assertStringContainsString('<p>' . htmlspecialchars($sentence) . '</p>', $this->page());
    }

    #[Test]
    #[TestDox('before the site is connected: one gesture, and no key to copy')]
    public function oneGesture(): void
    {
        $page = $this->page();

        self::assertStringContainsString('<h2>Connect this site to Delta-QA</h2><p>A window opens: sign in, or create your free account. No key to copy.</p>', $page);
        self::assertStringContainsString('<a class="button button-primary" data-delta-qa-connect href="https://gooddeal.example/wp-admin/admin-post.php?action=delta_qa_connect&_wpnonce=nonce-of-delta_qa_connect">Connect to Delta-QA</a>', $page);
        self::assertSame(1, substr_count($page, 'button-primary'));
        self::assertSame([], $this->deltaQa->calls);
    }

    #[Test]
    #[TestDox('a site in plain http says it, and offers no window that would end on a refusal')]
    public function plainHttp(): void
    {
        $this->home = 'http://gooddeal.example';
        $refusal = 'Delta-QA can connect a site only when its admin opens in HTTPS, at an address that starts with https://. Ask your host to turn on HTTPS, then come back to this page.';

        self::assertStringContainsString('<p class="delta-qa__refused">' . $refusal . '</p>', $this->page());
        self::assertStringNotContainsString('data-delta-qa-connect', $this->page());

        $this->ends(self::CONNECT);
        $this->assertSays($refusal);
        self::assertSame([], $this->deltaQa->calls);
    }

    #[Test]
    #[TestDox('a site under development, in http on this computer, opens the window: Delta-QA accepts the loopback')]
    public function loopback(): void
    {
        $this->home = 'http://localhost:8080';

        self::assertSame('http://localhost:8080/wp-admin/admin.php?page=delta-qa', $this->window()['redirect_uri']);
    }

    #[Test]
    #[TestDox('the window opens the authorization of Delta-QA, back to the page of the plugin; what it needs to come back is kept sealed')]
    public function opensTheWindow(): void
    {
        $query = $this->window();

        self::assertSame(self::PAGE, $query['redirect_uri']);
        self::assertSame(self::APP . '/api/cms/v1', $query['resource']);
        self::assertSame('S256', $query['code_challenge_method']);
        self::assertSame(['wordpress', 'plugin', 'wordpress', 'connect'], [$query['utm_source'], $query['utm_medium'], $query['utm_campaign'], $query['utm_content']]);
        self::assertSame(['description', 'register'], $this->deltaQa->calls);
        self::assertIsString($query['client_id']);
        self::assertIsString($this->transients['delta_qa_pending_7']);
        self::assertStringNotContainsString($query['client_id'], $this->transients['delta_qa_pending_7']);
        self::assertStringNotContainsString($query['client_id'], (string) base64_decode($this->transients['delta_qa_pending_7'], true));
    }

    #[Test]
    #[TestDox('the return creates the site, lists one page of each type and checks it; the address that carried the code is left')]
    public function connects(): void
    {
        self::assertSame(self::PAGE . '&delta-qa-done=1', $this->connect()->text());

        self::assertSame(['description', 'register', 'token', 'POST /sites', 'PUT pages', 'GET site', 'POST verifications'], $this->deltaQa->calls);
        self::assertSame([
            'name' => "GoodDeal, bons plans d'ici & d'ailleurs",
            'cms' => 'WORDPRESS',
            'cmsVersion' => '7.1',
            'language' => 'fr-FR',
            'timezone' => 'Europe/Paris',
        ], $this->deltaQa->declared);
        self::assertSame(['https://gooddeal.example/', 'https://gooddeal.example/?p=12'], $this->deltaQa->pages);
        self::assertTrue($this->deltaQa->isChecking());
        self::assertSame([], $this->transients, 'the return is read once, and there is nothing to add to the state of the site');
        self::assertStringContainsString('<p>This site is connected to Delta-QA: <b>gooddeal.example</b>.', $this->page());
        self::assertSame([], $this->logged());
    }

    #[Test]
    #[TestDox('the tokens are kept sealed, in an option WordPress does not load with every page')]
    public function tokensSealed(): void
    {
        $this->connect();

        $kept = $this->options['delta_qa_connection'];
        self::assertIsString($kept);
        self::assertFalse($this->autoloaded['delta_qa_connection']);
        foreach (['access-', 'refresh-', 'client-'] as $secret) {
            self::assertStringNotContainsString($secret, (string) base64_decode($kept, true));
        }
    }

    #[Test]
    #[TestDox('the page the window comes back to closes it, and says what there is to say to a browser without JavaScript, where it stays; the page of the plugin then says it once')]
    public function saidOnce(): void
    {
        $this->comesBack(['error' => 'access_denied', 'state' => 'of-no-window']);
        $_GET['delta-qa-done'] = '1';
        $page = $this->page();
        $_GET = [];

        self::assertStringContainsString('<div class="wrap delta-qa" data-delta-qa-done="1">', $page);
        self::assertStringContainsString('notice-error', $page);
        self::assertStringContainsString('notice-error', $this->page());
        self::assertStringNotContainsString('notice-error', $this->page());
    }

    #[Test]
    #[TestDox('the person cancels in the window: said, nothing is created nor kept')]
    public function cancelled(): void
    {
        $window = $this->ends(self::CONNECT)->text();
        $this->comesBack(['error' => 'access_denied', 'state' => $this->deltaQa->agrees($window)['state'], 'iss' => self::APP]);

        $this->assertSays('You cancelled the connection: nothing changed. Choose "Connect to Delta-QA" when you are ready.');
        self::assertSame(['description', 'register'], $this->deltaQa->calls);
        self::assertArrayNotHasKey('delta_qa_connection', $this->options);
    }

    #[Test]
    #[TestDox('cancelled, then connected: the page no longer says it was cancelled, though no script took that away')]
    public function cancelledThenConnected(): void
    {
        $window = $this->ends(self::CONNECT)->text();
        $this->comesBack(['error' => 'access_denied', 'state' => $this->deltaQa->agrees($window)['state'], 'iss' => self::APP]);

        $this->connect();

        $page = $this->page();
        self::assertStringContainsString('This site is connected to Delta-QA', $page);
        self::assertStringNotContainsString('You cancelled the connection', $page);
    }

    #[Test]
    #[TestDox('a return no one started — or a second one — is refused in a sentence, nothing sent; the site stays connected')]
    public function noWindowOpen(): void
    {
        $tooLate = 'The connection took too long, or was opened twice. Choose "Connect to Delta-QA" again, and finish in the window within 15 minutes.';
        $this->comesBack(['code' => 'a-code', 'state' => 'forged']);
        $this->assertSays($tooLate);
        self::assertSame([], $this->deltaQa->calls);

        $answer = $this->deltaQa->agrees($this->ends(self::CONNECT)->text());
        $this->comesBack($answer);
        $calls = $this->deltaQa->calls;
        $this->comesBack($answer);

        $this->assertSays($tooLate);
        self::assertSame($calls, $this->deltaQa->calls);
        self::assertStringContainsString('This site is connected to Delta-QA', $this->page());
    }

    #[Test]
    #[TestDox('the window of another plugin that comes back to its own page is none of ours')]
    public function anotherPlugin(): void
    {
        $_GET = ['page' => 'another-plugin', 'code' => 'a-code', 'state' => 'a-state'];
        $this->happens('admin_init');

        self::assertSame([], $this->transients);
        self::assertSame([], $this->deltaQa->calls);
    }

    #[Test]
    #[TestDox('the plugin installed again finds its site with its pages: kept as the person set them, nothing is checked')]
    public function installedAgain(): void
    {
        $this->connected();
        $this->deltaQa->pages = ['https://gooddeal.example/contact'];
        $this->isNotConnected();

        $this->connect();

        self::assertSame(['https://gooddeal.example/contact'], $this->deltaQa->pages);
        self::assertFalse($this->deltaQa->isChecking());
        self::assertStringContainsString('This site is connected to Delta-QA', $this->page());
    }

    #[Test]
    #[TestDox('beyond the plan, the site is not connected and the page says what to do; the access just given is withdrawn')]
    public function beyondThePlan(): void
    {
        $this->deltaQa->refuse('POST /sites', 402, 'PLAN_LIMIT_REACHED', params: ['limit' => 'SCENARIOS', 'max' => 15, 'current' => 15]);
        $this->connect();

        $this->assertSays('Your Delta-QA plan does not allow another site: each site counts as a journey. Move to a higher plan in Delta-QA, then choose "Connect to Delta-QA" again.');
        self::assertStringContainsString('data-delta-qa-connect', $this->page());
        self::assertSame([], $this->deltaQa->grants);
    }

    #[Test]
    #[TestDox('the site is connected though its first check could not start: both are said')]
    public function firstCheckRefused(): void
    {
        $this->deltaQa->refuse('POST verifications', 402, 'PLAN_LIMIT_REACHED', params: ['limit' => 'CHECKPOINTS', 'max' => 100, 'current' => 100]);
        $this->connect();

        $page = $this->page();
        self::assertStringContainsString('notice-warning inline"><p>' . htmlspecialchars('This site is connected, but its first check could not start. This month\'s checkpoints are used up: checks resume on the 1st of next month, or as soon as you move to a higher plan.') . '</p>', $page);
        self::assertStringContainsString('This site is connected to Delta-QA', $page);
    }

    #[Test]
    #[TestDox('connected to another workspace while a page waits on the connection of before: the site stays connected, and the page says its new state')]
    public function connectedAgainMeanwhile(): void
    {
        $this->connected();
        $this->isConnectedToAnotherWorkspaceWhileThisRequestWaits();

        $state = $this->state();

        self::assertSame('under_way', $state['state']);
        $this->request();
        self::assertStringContainsString('This site is connected to Delta-QA', $this->page());
        self::assertSame([], $this->logged());
    }

    #[Test]
    #[TestDox('connected to another workspace while an update is told: the first check covers it, the new site is not told of it')]
    public function connectedAgainWhileAnUpdateIsTold(): void
    {
        $this->connected();
        $this->pluginUpdated(self::WOOCOMMERCE, '9.5');
        $this->isConnectedToAnotherWorkspaceWhileThisRequestWaits();

        $this->told();

        self::assertSame(1, $this->deltaQa->checks);
        self::assertSame([], $this->deltaQa->updates);
        self::assertStringNotContainsString('Delta-QA has not checked your site after', $this->page());
        self::assertSame([], $this->logged());
    }

    #[Test]
    #[TestDox('a time zone set to an offset no city keeps all year: said before the window opens')]
    public function timezone(): void
    {
        $this->timezone = '+10:30';
        self::assertSame(self::PAGE . '&delta-qa-done=1', $this->ends(self::CONNECT)->text());

        $this->assertSays('Delta-QA needs the time zone of this site as a city. In Settings > General, choose the city nearest to you instead of a UTC offset, save, then choose "Connect to Delta-QA" again.');
        self::assertSame([], $this->deltaQa->calls);
    }

    #[Test]
    #[TestDox('Delta-QA out of reach when the window opens: said, and the window closes')]
    public function outOfReach(): void
    {
        $this->deltaQa->cut('description');
        self::assertSame(self::PAGE . '&delta-qa-done=1', $this->ends(self::CONNECT)->text());

        $this->assertSays('Delta-QA could not be reached. Your site is not affected: try again in a few minutes.');
    }

    #[Test]
    #[TestDox('only an administrator connects the site, or ends a connection')]
    public function administratorsOnly(): void
    {
        $this->canManage = false;

        self::assertSame(403, $this->ends(self::CONNECT)->status);
        self::assertSame(403, $this->comesBack(['code' => 'a-code', 'state' => 'a-state'])->status);
        self::assertSame([], $this->deltaQa->calls);
    }

    /** The access was withdrawn at Delta-QA: a request waits for another one to renew it, and a person connects the site again. */
    private function isConnectedToAnotherWorkspaceWhileThisRequestWaits(): void
    {
        $this->deltaQa->withdrawAccess();
        Time::$meanwhile = function (): void {
            Time::$meanwhile = null;
            $this->deltaQa->workspace = 'Another workspace';
            $this->deltaQa->checks = 0;
            $this->meanwhile(function (): void {
                $this->connect();
            });
        };
    }
}
