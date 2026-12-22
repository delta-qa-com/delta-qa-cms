<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress\Tests\Unit;

use DeltaQa\WordPress\Messages;
use DeltaQa\WordPress\Tests\Support\WordPressTestCase;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Exception\OAuthErrorException;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Failure\Failure;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Failure\FailureKind;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * The sentences no gesture of the other tests leads to.
 */
final class MessagesUnitTest extends WordPressTestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function reasons(): iterable
    {
        yield 'SCAN_NAVIGATION_TIMEOUT' => ['SCAN_NAVIGATION_TIMEOUT', 'A page of your site took too long to respond.'];
        yield 'SCAN_NETWORK_ERROR' => ['SCAN_NETWORK_ERROR', 'Your site was unreachable: network, DNS, certificate, or a redirect that never ends.'];
        yield 'SCAN_SITE_ANSWERED_ERROR' => ['SCAN_SITE_ANSWERED_ERROR', 'Your site answered with an error instead of showing a page. Open your pages in a private window of your browser, as your visitors see them: if you see an error, it needs fixing on your site.'];
        yield 'SCAN_SITE_REFUSED_REQUESTS' => ['SCAN_SITE_REFUSED_REQUESTS', 'Your site refused files of its own pages, though the check asked for no more than a browser does: it limits its visitors.'];
        yield 'SCAN_SERVER_PASSWORD_REQUIRED' => ['SCAN_SERVER_PASSWORD_REQUIRED', 'Your server asks for a password before showing the pages. Save its username and password in the workspace settings of Delta-QA.'];
        yield 'SCAN_LOCAL_ACCESS_NOT_ALLOWED' => ['SCAN_LOCAL_ACCESS_NOT_ALLOWED', 'A page of your site requested an address of a private network, which Delta-QA cannot open. If your site needs it, ask your team to make it reachable from the Internet.'];
        yield 'SITE_LOCAL_ACCESS_NOT_ALLOWED' => ['SITE_LOCAL_ACCESS_NOT_ALLOWED', 'Your site is protected by your network: Delta-QA cannot reach it from the Internet. To use Delta-QA securely on this site, contact support@delta-qa.com for an On-Premise installation.'];
        yield 'a code the plugin does not know' => ['SCAN_NEW_REASON', 'If it happens again, write to support@delta-qa.com with this reference: T-1.'];
    }

    #[Test]
    #[DataProvider('reasons')]
    #[TestDox('the latest check failed, $code: « $reason »')]
    public function failedChecks(string $code, string $reason): void
    {
        self::assertSame('Delta-QA could not finish the latest check of your site. ' . $reason . ' Choose "Check now" to run it again.', Messages::failedCheck($code, 'T-1'));
    }

    #[Test]
    #[TestDox('the latest check cancelled by a person is no failure: said as such, without a reference')]
    public function cancelled(): void
    {
        self::assertSame('The latest check was cancelled. Choose "Check now" to run it again.', Messages::failedCheck(null, null));
    }

    #[Test]
    #[TestDox('an error of the authorization gives its code; an error without a reference does not promise one')]
    public function errors(): void
    {
        self::assertSame(
            'The connection did not go through (invalid_scope). Choose "Connect to Delta-QA" again. If it fails again, write to support@delta-qa.com with this code.',
            Messages::of(new OAuthErrorException('invalid_scope', null)),
        );
        self::assertSame('Delta-QA answered with an error (NEW_CODE).', Messages::reason(new Failure(FailureKind::Refused, 'NEW_CODE')));
    }

    #[Test]
    #[TestDox('a failure the plugin does not know is a bug: raised, never hidden behind a sentence')]
    public function neverHidden(): void
    {
        $this->expectException(\LogicException::class);

        Messages::of(new \LogicException('a bug'));
    }
}
