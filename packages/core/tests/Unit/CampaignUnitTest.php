<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Tests\Unit;

use DeltaQa\Cms\Core\Campaign;
use DeltaQa\Cms\Core\Endpoint;
use DeltaQa\Cms\Core\Model\Cms;
use PHPUnit\Framework\TestCase;

final class CampaignUnitTest extends TestCase
{
    public function testALinkOfTheAdminSaysTheCmsThePluginAndThePlace(): void
    {
        self::assertSame(
            'https://app.delta-qa.com/sites?utm_source=wordpress&utm_medium=plugin&utm_campaign=wordpress&utm_content=see-site',
            Campaign::inAdmin(Cms::Wordpress, Endpoint::SAAS_URL)->link('https://app.delta-qa.com/sites', Campaign::SEE_SITE),
        );
        self::assertSame(
            'https://app.delta-qa.com/sites?utm_source=drupal&utm_medium=plugin&utm_campaign=drupal&utm_content=notice',
            Campaign::inAdmin(Cms::Drupal, Endpoint::SAAS_URL . '/')->link('https://app.delta-qa.com/sites', Campaign::NOTICE),
        );
    }

    public function testAnOnPremiseInstallationHasNothingToMeasure(): void
    {
        $url = 'https://qa.example.com/oauth/authorize?client_id=c-1';

        self::assertSame($url, Campaign::inAdmin(Cms::Wordpress, 'https://qa.example.com')->link($url, Campaign::CONNECT));
    }

    public function testTheParametersOfTheLinkAreKeptAndItsFragmentStaysLast(): void
    {
        self::assertSame(
            'https://app.delta-qa.com/oauth/authorize?client_id=c-1&state=a%2Bb'
            . '&utm_source=wordpress&utm_medium=plugin&utm_campaign=wordpress&utm_content=connect#consent',
            Campaign::inAdmin(Cms::Wordpress, Endpoint::SAAS_URL)
                ->link('https://app.delta-qa.com/oauth/authorize?client_id=c-1&state=a%2Bb#consent', Campaign::CONNECT),
        );
    }

    public function testACampaignParameterAlreadyThereIsNeverOverwritten(): void
    {
        self::assertSame(
            'https://app.delta-qa.com/v?utm_source=mail&utm_medium=plugin&utm_campaign=drupal&utm_content=notice',
            Campaign::inAdmin(Cms::Drupal, Endpoint::SAAS_URL)->link('https://app.delta-qa.com/v?utm_source=mail', Campaign::NOTICE),
        );
    }

    public function testTheStoresAndTheRepositoryHaveTheirOwnSource(): void
    {
        self::assertSame(
            'https://delta-qa.com/terms?utm_source=wordpress.org&utm_medium=store&utm_campaign=wordpress&utm_content=terms',
            Campaign::inStore(Cms::Wordpress)->link('https://delta-qa.com/terms', 'terms'),
        );
        self::assertSame(
            'https://delta-qa.com?utm_source=drupal.org&utm_medium=store&utm_campaign=drupal&utm_content=homepage',
            Campaign::inStore(Cms::Drupal)->link('https://delta-qa.com', 'homepage'),
        );
        self::assertSame(
            'https://delta-qa.com?utm_source=github&utm_medium=readme&utm_campaign=safe-updates&utm_content=repository',
            Campaign::inReadme()->link('https://delta-qa.com', 'repository'),
        );
        self::assertSame(
            'https://delta-qa.com?utm_source=github&utm_medium=readme&utm_campaign=drupal&utm_content=drupal-module',
            Campaign::inReadme(Cms::Drupal)->link('https://delta-qa.com', 'drupal-module'),
        );
    }

    public function testEachPackageOnPackagistSaysItsExtension(): void
    {
        self::assertSame(
            'https://delta-qa.com?utm_source=packagist&utm_medium=composer&utm_campaign=wordpress&utm_content=homepage',
            Campaign::inPackagist(Cms::Wordpress)->link('https://delta-qa.com', 'homepage'),
        );
        self::assertSame(
            'https://delta-qa.com?utm_source=packagist&utm_medium=composer&utm_campaign=drupal&utm_content=homepage',
            Campaign::inPackagist(Cms::Drupal)->link('https://delta-qa.com', 'homepage'),
        );
        self::assertSame(
            'https://delta-qa.com?utm_source=packagist&utm_medium=composer&utm_campaign=safe-updates&utm_content=homepage',
            Campaign::inPackagist()->link('https://delta-qa.com', 'homepage'),
        );
    }

    public function testAPlaceIsAWordOfTheAddress(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Campaign::inReadme()->link('https://delta-qa.com', 'See in Delta-QA');
    }
}
