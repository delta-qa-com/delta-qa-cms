<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Tests\Support;

use DeltaQa\Cms\Core\OAuth\Connection;
use DeltaQa\Cms\Core\OAuth\ConnectionStore;

final class MemoryConnectionStore implements ConnectionStore
{
    public int $saves = 0;

    public function __construct(public ?Connection $connection = null)
    {
    }

    public function load(): ?Connection
    {
        return $this->connection;
    }

    public function save(Connection $connection): void
    {
        $this->connection = $connection;
        ++$this->saves;
    }
}
