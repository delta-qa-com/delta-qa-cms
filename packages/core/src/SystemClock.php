<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core;

/**
 * The clock of the server the CMS runs on.
 */
final class SystemClock implements ClockInterface {

  /**
   * {@inheritdoc}
   */
  public function now(): \DateTimeImmutable {
    return new \DateTimeImmutable('@' . time());
  }

  /**
   * {@inheritdoc}
   */
  public function wait(int $seconds): void {
    sleep($seconds);
  }

}
