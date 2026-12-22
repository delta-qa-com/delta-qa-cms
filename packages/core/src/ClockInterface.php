<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core;

/**
 * The present, given to what decides by it, and the way to let time pass.
 */
interface ClockInterface {

  /**
   * Returns the present moment.
   */
  public function now(): \DateTimeImmutable;

  /**
   * Lets this process wait.
   *
   * It lasts a second or so, and never while a visitor waits for a page.
   */
  public function wait(int $seconds): void;

}
