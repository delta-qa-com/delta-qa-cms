<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Model;

/**
 * An update of the site that has just finished, as one call says it. An update of several extensions at once is
 * one update, its items naming each; beyond {@see self::MAX_ITEMS} of them, it is said in parts
 * ({@see self::inParts()}), which the verification still waiting its turn takes together.
 */
final class Update
{
    /** The most pieces of software one call names. */
    public const MAX_ITEMS = 20;

    /**
     * @param bool             $automatic true when the CMS made the update by itself, no person in the admin
     * @param list<UpdateItem> $items     what it moved, 1 to {@see self::MAX_ITEMS} items
     *
     * @throws \InvalidArgumentException when it names no item, or more than one call holds
     */
    public function __construct(
        public readonly UpdateKind $kind,
        public readonly bool $automatic,
        public readonly array $items,
    ) {
        if ($items === [] || count($items) > self::MAX_ITEMS) {
            throw new \InvalidArgumentException(sprintf('An update names 1 to %d pieces of software: %d given', self::MAX_ITEMS, count($items)));
        }
    }

    /**
     * What moved at once, in as many calls as it takes: {@see self::MAX_ITEMS} items each, in their order.
     *
     * @param list<UpdateItem> $items what moved
     *
     * @return list<self> the parts, none when nothing moved
     */
    public static function inParts(UpdateKind $kind, bool $automatic, array $items): array
    {
        return array_map(
            static fn (array $part): self => new self($kind, $automatic, $part),
            array_chunk($items, self::MAX_ITEMS),
        );
    }

    /**
     * Reads back an update kept as its JSON, for a deferred task of the CMS.
     *
     * @param array<array-key, mixed> $json what {@see self::toJson()} gave
     *
     * @throws \UnexpectedValueException when it is not an update
     * @throws \InvalidArgumentException when it names no item, or more than one call holds
     */
    public static function fromJson(array $json): self
    {
        $kind = is_string($json['kind'] ?? null) ? UpdateKind::tryFrom($json['kind']) : null;
        $automatic = $json['automatic'] ?? null;
        $items = $json['items'] ?? null;
        if ($kind === null || !is_bool($automatic) || !is_array($items) || !array_is_list($items)) {
            throw new \UnexpectedValueException('A kept update has a kind, whether it was automatic, and its items');
        }

        return new self($kind, $automatic, array_map(static function (mixed $item): UpdateItem {
            if (!is_array($item) || !is_string($item['name'] ?? null) || !is_string($item['from'] ?? null) || !is_string($item['to'] ?? null)) {
                throw new \UnexpectedValueException('A kept item of an update has a name and its versions before and after');
            }

            return new UpdateItem($item['name'], $item['from'], $item['to']);
        }, $items));
    }

    /**
     * @return array{kind: string, automatic: bool, items: list<array{name: string, from: string, to: string}>}
     */
    public function toJson(): array
    {
        return [
            'kind' => $this->kind->value,
            'automatic' => $this->automatic,
            'items' => array_map(static fn (UpdateItem $item): array => $item->toJson(), $this->items),
        ];
    }
}
