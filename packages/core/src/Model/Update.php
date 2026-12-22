<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Model;

/**
 * An update of the site that has just finished, as one call says it.
 *
 * An update of several extensions at once is one update: its items name each.
 */
final class Update {

  /**
   * The most pieces of software one call names.
   */
  public const MAX_ITEMS = 20;

  /**
   * Constructs a new Update object.
   *
   * @param \DeltaQa\Cms\Core\Model\UpdateKind $kind
   *   What the update moved.
   * @param bool $automatic
   *   TRUE when the CMS made the update by itself, with no person in the admin.
   * @param list<\DeltaQa\Cms\Core\Model\UpdateItem> $items
   *   The software it moved: one item at least, MAX_ITEMS at most.
   *
   * @throws \InvalidArgumentException
   *   When the update names no item, or more than one call holds.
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
   * Returns the update as Delta-QA receives it.
   *
   * @return array{kind: string, automatic: bool, items: list<array{name: string, from: string, to: string}>}
   *   Its fields, by name.
   */
  public function toJson(): array {
    return [
      'kind' => $this->kind->value,
      'automatic' => $this->automatic,
      'items' => array_map(static fn (UpdateItem $item): array => $item->toJson(), $this->items),
    ];
  }

}
