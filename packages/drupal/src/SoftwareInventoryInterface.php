<?php

declare(strict_types=1);

namespace Drupal\delta_qa;

/**
 * The software of this site and their versions, as the files say it now.
 */
interface SoftwareInventoryInterface {

  /**
   * Each piece of software of this site that has a version, by kind.
   *
   * @return array{core: array<string, array{name: string, version: string}>, module: array<string, array{name: string, version: string}>, theme: array<string, array{name: string, version: string}>}
   *   Drupal itself, the installed modules and themes that are not part of
   *   Drupal, each by its machine name.
   */
  public function current(): array;

}
