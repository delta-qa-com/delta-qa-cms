<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress;

use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Exception\ConnectionLostException;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Link\Unlinked;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\OAuth\Connection;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\OAuth\ConnectionStoreInterface;

/**
 * The connection of the site, kept sealed ({@see SecretBox}) in an option that WordPress never loads with every
 * page. Its tokens are never shown, never logged.
 */
final class OptionConnectionStore implements ConnectionStoreInterface
{
    public const OPTION = 'delta_qa_connection';

    public function load(): ?Connection
    {
        $sealed = get_option(self::OPTION, null);
        if ($sealed === null) {
            return null;
        }
        try {
            return Connection::fromArray(SecretBox::open($sealed));
        } catch (UnreadableSecretException | \InvalidArgumentException $unreadable) {
            throw new ConnectionLostException('The connection kept for this site cannot be read', Unlinked::KeysChanged, $unreadable); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- a cause, not a text.
        }
    }

    public function reload(): ?Connection
    {
        SiteOptions::refresh(self::OPTION);

        return $this->load();
    }

    public function save(Connection $connection): void
    {
        SiteOptions::write(self::OPTION, SecretBox::seal($connection->toArray()), false);
    }

    public function forget(): void
    {
        SiteOptions::delete(self::OPTION);
    }
}
