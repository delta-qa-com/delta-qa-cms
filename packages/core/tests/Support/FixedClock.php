<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Tests\Support;

use DeltaQa\Cms\Core\ClockInterface;

/**
 * A clock the test sets.
 *
 * A process that waits moves it forward, and lets another process act
 * meanwhile.
 */
final class FixedClock implements ClockInterface {

  /**
   * The seconds waited, in all.
   */
  public int $waited = 0;

  /**
   * What another process does while this one waits.
   *
   * @var (\Closure(): void)|null
   */
  public ?\Closure $meanwhile = NULL;

  public function __construct(public \DateTimeImmutable $now) {
  }

  /**
   * {@inheritdoc}
   */
  public function now(): \DateTimeImmutable {
    return $this->now;
  }

  /**
   * {@inheritdoc}
   */
  public function wait(int $seconds): void {
    $this->waited += $seconds;
    $this->pass($seconds);
    if ($this->meanwhile !== NULL) {
      ($this->meanwhile)();
    }
  }

  /**
   * Lets time pass.
   *
   * @param int $seconds
   *   The seconds that pass, less than 0 for a clock put back.
   */
  public function pass(int $seconds): void {
    $this->now = $this->now->modify(sprintf('%+d seconds', $seconds));
  }

}
