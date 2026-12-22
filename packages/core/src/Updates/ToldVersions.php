<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Updates;

use DeltaQa\Cms\Core\Link\Kept;
use DeltaQa\Cms\Core\Link\MemoryInterface;

/**
 * The versions Delta-QA was told, compared with those of the files.
 *
 * What differs moved, and is said once. A piece of software the site starts to
 * run is noted as it is, since installing is no update; one that left is
 * forgotten. A version is noted as told only once Delta-QA answered.
 */
final class ToldVersions {

  public function __construct(private readonly MemoryInterface $memory) {
  }

  /**
   * Whether nothing was ever noted for this site.
   */
  public function none(): bool {
    return $this->memory->read(Kept::Told) === NULL;
  }

  /**
   * Notes the versions as they are.
   *
   * A check of the site covers them: there is nothing to say of them.
   *
   * @param list<\DeltaQa\Cms\Core\Updates\Software> $installed
   *   The software of the site.
   */
  public function cover(array $installed): void {
    $told = [];
    foreach ($installed as $software) {
      if ($software->active && $software->version !== NULL) {
        $told[$software->kind->value][$software->key] = $software->version;
      }
    }
    $this->memory->write(Kept::Told, $told);
  }

  /**
   * Returns what moved since it was told.
   *
   * What came is noted, and what left forgotten, by the same call.
   *
   * @param list<\DeltaQa\Cms\Core\Updates\Software> $installed
   *   The software of the site.
   *
   * @return list<\DeltaQa\Cms\Core\Updates\Move>
   *   What moved.
   */
  public function moves(array $installed): array {
    $before = $this->told();
    $told = [];
    $moves = [];
    foreach ($installed as $software) {
      $version = $before[$software->kind->value][$software->key] ?? NULL;
      $move = $version === NULL ? NULL : Move::from($version, $software);
      if ($move !== NULL) {
        $moves[] = $move;
      }
      // What the site no longer runs leaves the list, unless an update of it is
      // still to be said.
      $kept = $version ?? $software->version;
      if ($kept !== NULL && ($software->active || $move !== NULL)) {
        $told[$software->kind->value][$software->key] = $kept;
      }
    }
    if ($told !== $before) {
      $this->memory->write(Kept::Told, $told);
    }

    return $moves;
  }

  /**
   * Notes the new versions as told: Delta-QA answered.
   *
   * @param list<\DeltaQa\Cms\Core\Updates\Move> $moves
   *   What was told.
   */
  public function said(array $moves): void {
    $told = $this->told();
    foreach ($moves as $move) {
      $told[$move->software->kind->value][$move->software->key] = $move->to;
    }
    $this->memory->write(Kept::Told, $told);
  }

  /**
   * Returns the versions told.
   *
   * @return array<array-key, array<array-key, string>>
   *   The versions by kind, then by what names the software.
   */
  private function told(): array {
    $told = [];
    foreach ($this->memory->read(Kept::Told) ?? [] as $kind => $versions) {
      if (is_array($versions)) {
        $told[$kind] = array_filter($versions, is_string(...));
      }
    }

    return $told;
  }

}
