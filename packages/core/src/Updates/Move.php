<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Updates;

use DeltaQa\Cms\Core\Model\UpdateItem;

/**
 * A piece of software whose version is not the one Delta-QA was told.
 */
final class Move {

  private function __construct(
    public readonly Software $software,
    public readonly string $from,
    public readonly string $to,
  ) {
  }

  /**
   * Compares a piece of software with what Delta-QA was told of it.
   *
   * @param string $told
   *   The version Delta-QA was told last.
   * @param \DeltaQa\Cms\Core\Updates\Software $software
   *   The software, as its files say it now.
   *
   * @return self|null
   *   What moved. NULL when nothing did, or when its version cannot be read
   *   now.
   */
  public static function from(string $told, Software $software): ?self {
    return $software->version === NULL || $software->version === $told ? NULL : new self($software, $told, $software->version);
  }

  /**
   * Returns the move as an update names it.
   */
  public function item(): UpdateItem {
    return new UpdateItem($this->software->name, $this->from, $this->to);
  }

}
