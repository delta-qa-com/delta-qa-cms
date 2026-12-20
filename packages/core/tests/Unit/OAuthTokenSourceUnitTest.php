<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Tests\Unit;

use DeltaQa\Cms\Core\Endpoint;
use DeltaQa\Cms\Core\Exception\NotConnectedException;
use DeltaQa\Cms\Core\OAuth\Connection;
use DeltaQa\Cms\Core\OAuth\OAuthClient;
use DeltaQa\Cms\Core\OAuth\OAuthTokenSource;
use DeltaQa\Cms\Core\Tests\Support\FakeTransport;
use DeltaQa\Cms\Core\Tests\Support\FixedClock;
use DeltaQa\Cms\Core\Tests\Support\MemoryConnectionStore;
use PHPUnit\Framework\TestCase;

final class OAuthTokenSourceUnitTest extends TestCase
{
    private FakeTransport $transport;

    private FixedClock $clock;

    protected function setUp(): void
    {
        $this->transport = new FakeTransport();
        $this->clock = new FixedClock(new \DateTimeImmutable('2026-12-18T10:00:00Z'));
    }

    public function testASiteWithoutConnectionIsNotConnected(): void
    {
        $this->expectException(NotConnectedException::class);

        $this->source(new MemoryConnectionStore())->accessToken();
    }

    public function testAValidTokenIsGivenAsItIs(): void
    {
        $store = new MemoryConnectionStore(self::expiringAt('2026-12-18T10:05:00Z'));

        self::assertSame('access-1', $this->source($store)->accessToken());
        self::assertSame([], $this->transport->requests);
        self::assertSame(0, $store->saves);
    }

    public function testATokenExpiringWithinAMinuteIsRenewedAndTheRenewalStored(): void
    {
        $store = new MemoryConnectionStore(self::expiringAt('2026-12-18T10:00:59Z'));
        $this->transport->answer(200, [
            'issuer' => 'https://app.delta-qa.com',
            'authorization_endpoint' => 'https://app.delta-qa.com/api/oauth/authorize',
            'token_endpoint' => 'https://app.delta-qa.com/api/oauth/token',
            'registration_endpoint' => 'https://app.delta-qa.com/api/oauth/register',
            'code_challenge_methods_supported' => ['S256'],
        ])->answer(200, ['access_token' => 'access-2', 'token_type' => 'Bearer', 'expires_in' => 3600, 'refresh_token' => 'refresh-2']);

        self::assertSame('access-2', $this->source($store)->accessToken());
        self::assertSame(1, $store->saves);
        self::assertNotNull($store->connection);
        self::assertSame('refresh-2', $store->connection->refreshToken);
    }

    private function source(MemoryConnectionStore $store): OAuthTokenSource
    {
        return new OAuthTokenSource($store, new OAuthClient(Endpoint::saas(), $this->transport, $this->clock), $this->clock);
    }

    private static function expiringAt(string $moment): Connection
    {
        return new Connection('client-1', 'access-1', 'refresh-1', new \DateTimeImmutable($moment));
    }
}
