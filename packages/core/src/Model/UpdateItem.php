<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Model;

/**
 * A piece of software an update moved, and its versions before and after (« WooCommerce 9.5 → 9.5.1 »).
 */
final class UpdateItem
{
    public function __construct(
        public readonly string $name,
        public readonly string $from,
        public readonly string $to,
    ) {
    }

    /**
     * @return array{name: string, from: string, to: string}
     */
    public function toJson(): array
    {
        return ['name' => $this->name, 'from' => $this->from, 'to' => $this->to];
    }
}
