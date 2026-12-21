<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress;

use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Exception\ApiException;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Exception\AuthorizationResponseException;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Exception\DeltaQaException;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Exception\NotConnectedException;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Exception\OAuthErrorException;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Exception\SiteNotFoundException;

/**
 * What the admin says of a failure, in the language of the person. Never a token, never the text of an exception
 * other than the sentence Delta-QA wrote for the person and the ticket to quote.
 */
final class Messages
{
    /**
     * @param \Throwable $failure a failure of the connection or of a call to Delta-QA
     *
     * @return string the sentence to show
     *
     * @throws \Throwable the failure itself, when it is none the plugin knows: it is not hidden behind a sentence
     */
    public static function of(\Throwable $failure): string
    {
        return match (true) {
            $failure instanceof OAuthErrorException && $failure->error === 'access_denied'
                => __('You cancelled the connection: nothing changed. Choose "Connect to Delta-QA" when you are ready.', 'delta-qa'),
            $failure instanceof OAuthErrorException
                => sprintf(
                    /* translators: %s: the OAuth error code Delta-QA answered */
                    __('The connection did not go through (%s). Choose "Connect to Delta-QA" again. If it fails again, write to support@delta-qa.com with this code.', 'delta-qa'),
                    $failure->error,
                ),
            $failure instanceof AuthorizationResponseException, $failure instanceof NoAuthorizationUnderWayException
                => __('The connection took too long, or was opened twice. Choose "Connect to Delta-QA" again, and finish in the window within 15 minutes.', 'delta-qa'),
            $failure instanceof ReturnAddressRefusedException => ReturnAddressPolicy::refusal(),
            $failure instanceof UnnamedTimezoneException
                => __('Delta-QA needs the time zone of this site as a city. In Settings > General, choose the city nearest to you instead of a UTC offset, save, then choose "Connect to Delta-QA" again.', 'delta-qa'),
            $failure instanceof UnreadableSecretException, $failure instanceof NotConnectedException
                => __('This site needs to connect to Delta-QA again: its connection is locked with the security keys of the site, and these keys changed. Hosts change them, for example, when they move a site. Choose "Connect to Delta-QA".', 'delta-qa'),
            $failure instanceof SiteNotFoundException
                => __('This site was removed from Delta-QA, so it is no longer checked. Choose "Connect to Delta-QA" to add it back.', 'delta-qa'),
            $failure instanceof SiteNotLinkedException
                => __('This site is not connected to Delta-QA yet. Choose "Connect to Delta-QA" first.', 'delta-qa'),
            $failure instanceof ApiException
                => sprintf(
                    /* translators: 1: what Delta-QA answered, in a sentence; 2: the reference the support asks for */
                    __('Delta-QA: %1$s If you need help, write to support@delta-qa.com with this reference: %2$s', 'delta-qa'),
                    $failure->serverMessage,
                    $failure->ticket,
                ),
            $failure instanceof DeltaQaException
                => __('Delta-QA could not be reached. Your site is not affected: try again in a few minutes.', 'delta-qa'),
            default => throw $failure,
        };
    }
}
