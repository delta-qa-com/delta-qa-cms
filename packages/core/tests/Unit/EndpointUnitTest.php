<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Tests\Unit;

use DeltaQa\Cms\Core\Endpoint;
use PHPUnit\Framework\TestCase;

final class EndpointUnitTest extends TestCase
{
    public function testTheServiceAnswersAtItsAddress(): void
    {
        $endpoint = Endpoint::saas();

        self::assertSame('https://app.delta-qa.com/api/cms/v1', $endpoint->apiBaseUrl);
        self::assertSame('https://app.delta-qa.com/api/cms/v1', $endpoint->resource());
        self::assertSame('https://app.delta-qa.com/.well-known/oauth-authorization-server', $endpoint->authorizationServerMetadataUrl);
    }

    public function testAnInstallationNamesItsOwnAddress(): void
    {
        self::assertSame('https://qa.example.com/api/cms/v1', Endpoint::forApp('https://qa.example.com/')->apiBaseUrl);
    }

    public function testAnAddressThatIsNotAbsoluteIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Endpoint::forApp('app.delta-qa.com');
    }

    public function testAnAddressOfAnotherSchemeIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Endpoint::forApp('ftp://app.delta-qa.com');
    }
}
