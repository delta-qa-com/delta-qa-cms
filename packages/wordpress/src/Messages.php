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
                => __('The connection was cancelled. Nothing was linked.', 'delta-qa'),
            $failure instanceof OAuthErrorException
                => sprintf(
                    /* translators: %s: the OAuth error code Delta-QA answered */
                    __('Delta-QA refused the connection (%s). Connect again.', 'delta-qa'),
                    $failure->error,
                ),
            $failure instanceof AuthorizationResponseException, $failure instanceof NoAuthorizationUnderWayException
                => __('The connection window came back too late, or twice. Connect again.', 'delta-qa'),
            $failure instanceof ReturnAddressRefusedException => ReturnAddressPolicy::refusal(),
            $failure instanceof UnnamedTimezoneException
                => __('The time zone of this site is an offset Delta-QA cannot name: choose a city in Settings > General, then connect again.', 'delta-qa'),
            $failure instanceof UnreadableSecretException, $failure instanceof NotConnectedException
                => __('The connection to Delta-QA can no longer be read: the secret keys of wp-config.php changed. Connect again.', 'delta-qa'),
            $failure instanceof SiteNotFoundException
                => __('This site is no longer linked to Delta-QA: it was deleted there. Connect to Delta-QA to link it again.', 'delta-qa'),
            $failure instanceof SiteNotLinkedException
                => __('This site is not linked to Delta-QA: connect to Delta-QA first.', 'delta-qa'),
            $failure instanceof ApiException
                => sprintf(
                    /* translators: 1: the reason Delta-QA gave, in a sentence; 2: the ticket to quote to the support */
                    __('Delta-QA refused: %1$s Ticket to quote to the support: %2$s', 'delta-qa'),
                    $failure->serverMessage,
                    $failure->ticket,
                ),
            $failure instanceof DeltaQaException
                => __('Delta-QA could not be reached. Try again in a moment.', 'delta-qa'),
            default => throw $failure,
        };
    }
}
