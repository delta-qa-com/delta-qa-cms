<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress;

use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\OAuth\Connection;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\OAuth\ConnectionStore;

/**
 * The connection of the site, kept sealed ({@see SecretBox}) in an option that WordPress never loads with every
 * page. Its tokens are never shown, never logged.
 */
final class OptionConnectionStore implements ConnectionStore
{
    public const OPTION = 'delta_qa_connection';

    /**
     * @throws UnreadableSecretException when the stored connection was sealed with other secret keys
     */
    public function load(): ?Connection
    {
        $sealed = get_option(self::OPTION, null);
        if ($sealed === null || $sealed === false) {
            return null;
        }
        if (!is_string($sealed)) {
            throw new UnreadableSecretException('The stored connection is not a sealed value');
        }
        $stored = json_decode(SecretBox::open($sealed), true, 4, JSON_THROW_ON_ERROR);
        if (!is_array($stored)) {
            throw new UnreadableSecretException('The stored connection is not a connection');
        }

        return Connection::fromArray($stored);
    }

    public function save(Connection $connection): void
    {
        // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- JSON_THROW_ON_ERROR raises where wp_json_encode() would answer false.
        update_option(self::OPTION, SecretBox::seal(json_encode($connection->toArray(), JSON_THROW_ON_ERROR)), false);
    }

    public function forget(): void
    {
        delete_option(self::OPTION);
    }
}
