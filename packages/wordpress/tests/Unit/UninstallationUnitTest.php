<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress\Tests\Unit;

use DeltaQa\WordPress\Linking;
use DeltaQa\WordPress\OptionConnectionStore;
use DeltaQa\WordPress\PendingJudgement;
use DeltaQa\WordPress\Tests\Support\FakeTransport;
use DeltaQa\WordPress\Tests\Support\WordPressTestCase;
use DeltaQa\WordPress\Uninstallation;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Endpoint;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\OAuth\Connection;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\OAuth\OAuthClient;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\SystemClock;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * The deletion of the plugin: the access withdrawn at Delta-QA, then the settings deleted.
 */
final class UninstallationUnitTest extends WordPressTestCase
{
    private const APP = 'https://app.delta-qa.test';

    private FakeTransport $delta;

    /** @var list<string> */
    private array $log = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->delta = new FakeTransport();
        $this->options[Linking::CLIENT_OPTION] = ['clientId' => 'client-1'];
        $this->options[Linking::SITE_OPTION] = ['id' => 'site-1'];
        $this->options[PendingJudgement::OPTION] = ['pages' => 1, 'launches' => [], 'url' => 'https://app.delta-qa.test/v'];
        $this->transients[PendingJudgement::FRESH_TRANSIENT] = 1;
    }

    private function linked(): void
    {
        (new OptionConnectionStore())->save(new Connection('client-1', 'dqo_access', 'dqr_refresh', new \DateTimeImmutable('+1 hour')));
    }

    private function uninstall(): void
    {
        (new Uninstallation(
            new OptionConnectionStore(),
            new OAuthClient(Endpoint::forApp(self::APP), $this->delta, new SystemClock()),
            function (string $sentence): void {
                $this->log[] = $sentence;
            },
        ))->run();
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

    private function assertForgotten(): void
    {
        self::assertArrayNotHasKey(OptionConnectionStore::OPTION, $this->options);
        self::assertArrayNotHasKey(Linking::CLIENT_OPTION, $this->options);
        self::assertArrayNotHasKey(Linking::SITE_OPTION, $this->options);
        self::assertArrayNotHasKey(PendingJudgement::OPTION, $this->options);
        self::assertArrayNotHasKey(PendingJudgement::FRESH_TRANSIENT, $this->transients);
    }

    #[Test]
    #[TestDox('the deletion withdraws the access at Delta-QA, then deletes the settings')]
    public function withdrawn(): void
    {
        $this->linked();
        $this->answerTheServer();
        $this->delta->answer(200);

        $this->uninstall();

        self::assertSame([], $this->log);
        self::assertSame(['GET ' . self::APP . '/.well-known/oauth-authorization-server', 'POST ' . self::APP . '/api/oauth/revoke'], $this->delta->calls());
        self::assertSame('dqr_refresh', $this->delta->form(1)['token']);
        self::assertSame('client-1', $this->delta->form(1)['client_id']);
        $this->assertForgotten();
        self::assertSame([], $this->log);
    }

    #[Test]
    #[TestDox('Delta-QA refuses the withdrawal: it is said in the error log, without a token, and the settings are deleted all the same')]
    public function refused(): void
    {
        $this->linked();
        $this->answerTheServer();
        $this->delta->answer(503, ['code' => 'SERVER_STARTING', 'message' => 'Delta-QA is starting.', 'params' => [], 'ticket' => 'T-9']);

        $this->uninstall();

        self::assertCount(1, $this->log);
        self::assertStringContainsString('could not be withdrawn', $this->log[0]);
        self::assertStringContainsString('Withdraw it in Delta-QA', $this->log[0]);
        self::assertStringNotContainsString('dqr_', $this->log[0]);
        self::assertStringNotContainsString('dqo_', $this->log[0]);
        $this->assertForgotten();
    }

    #[Test]
    #[TestDox('a connection sealed with other secret keys cannot be withdrawn: said, and deleted')]
    public function unreadable(): void
    {
        $this->linked();
        $this->salt = 'other-keys';

        $this->uninstall();

        self::assertCount(1, $this->log);
        self::assertSame([], $this->delta->requests);
        $this->assertForgotten();
    }

    #[Test]
    #[TestDox('a site never linked has nothing to withdraw: nothing sent, nothing said')]
    public function neverLinked(): void
    {
        $this->uninstall();

        self::assertSame([], $this->delta->requests);
        self::assertSame([], $this->log);
        $this->assertForgotten();
    }
}
