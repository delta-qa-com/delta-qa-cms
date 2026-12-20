<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\Cms\Core\OAuth;

use DeltaQa\Cms\Core\Clock;
use DeltaQa\Cms\Core\Exception\NotConnectedException;
use DeltaQa\Cms\Core\Token\TokenSource;

/**
 * The access token of the stored connection, renewed — and the renewal stored — when it expires within a
 * minute.
 */
final class OAuthTokenSource implements TokenSource
{
    private const MARGIN = '+60 seconds';

    public function __construct(
        private readonly ConnectionStore $store,
        private readonly OAuthClient $client,
        private readonly Clock $clock,
    ) {
    }

    /**
     * @throws NotConnectedException when the site holds no connection
     */
    public function accessToken(): string
    {
        $connection = $this->store->load();
        if ($connection === null) {
            throw new NotConnectedException('The site is not connected to Delta-QA');
        }
        if ($connection->expiresBefore($this->clock->now()->modify(self::MARGIN))) {
            $connection = $this->client->refresh($connection);
            $this->store->save($connection);
        }

        return $connection->accessToken;
    }
}
