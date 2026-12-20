<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\Cms\Core\OAuth;

/**
 * Where the CMS keeps the connection of its site: an option of WordPress, the state of Drupal.
 */
interface ConnectionStore
{
    /**
     * @return Connection|null null when the site is not connected
     */
    public function load(): ?Connection;

    public function save(Connection $connection): void;
}
