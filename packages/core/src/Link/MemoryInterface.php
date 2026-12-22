<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Link;

/**
 * Where the CMS keeps what the extension remembers between two requests.
 *
 * It is the options of WordPress, or the state of Drupal. It never holds a
 * secret: the connection has its own store.
 */
interface MemoryInterface {

  /**
   * Returns what is kept under a name.
   *
   * @param \DeltaQa\Cms\Core\Link\Kept $what
   *   The name.
   *
   * @return array<array-key, mixed>|null
   *   What is kept. NULL when nothing is.
   */
  public function read(Kept $what): ?array;

  /**
   * Forgets what this process has read.
   *
   * Another process may have written since, and the next reads must say it.
   */
  public function refresh(): void;

  /**
   * Keeps something under a name.
   *
   * @param \DeltaQa\Cms\Core\Link\Kept $what
   *   The name.
   * @param array<array-key, mixed> $value
   *   What to keep: scalars, NULL, and arrays of them.
   */
  public function write(Kept $what, array $value): void;

  /**
   * Forgets what is kept under a name.
   */
  public function forget(Kept $what): void;

}
