<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Token;

use DeltaQa\Cms\Core\Exception\DeltaQaException;

/**
 * Gives the bearer token of a call: the access token of the connection a person gave the site
 * ({@see \DeltaQa\Cms\Core\OAuth\OAuthTokenSource}), or a workspace API key ({@see ApiKey}).
 */
interface TokenSource
{
    /**
     * @throws DeltaQaException when no token can be given: the site is not connected, a refresh is refused
     */
    public function accessToken(): string;
}
