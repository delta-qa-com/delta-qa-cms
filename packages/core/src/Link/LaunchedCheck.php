<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Link;

use DeltaQa\Cms\Core\Model\Site;

/**
 * A check launched from here, until its result is read.
 *
 * Delta-QA says the last finished check of a site, never that one is under way.
 * What was finished just before the launch is kept, and the check is over once
 * something else is.
 */
final class LaunchedCheck {

  /**
   * Past this time without a result, the check is no longer awaited.
   */
  public const AWAITED_SECONDS = 7200;

  private function __construct(
    private readonly int $since,
    private readonly ?string $finished,
    private readonly ?string $failed,
  ) {
  }

  /**
   * Returns the check launched now.
   *
   * @param \DeltaQa\Cms\Core\Model\Site|null $before
   *   The site, read just before the launch. NULL for a site Delta-QA has just
   *   created.
   * @param \DateTimeImmutable $now
   *   The present moment.
   *
   * @return self
   *   The check.
   */
  public static function after(?Site $before, \DateTimeImmutable $now): self {
    return new self($now->getTimestamp(), $before?->lastVerification?->id, $before?->lastFailedVerification?->id);
  }

  /**
   * Whether the result of the check is still awaited.
   */
  public function isUnderWay(Site $site, \DateTimeImmutable $now): bool {
    // A clock put back leaves the launch in the future: it is awaited no longer
    // than another one.
    return $site->lastVerification?->id === $this->finished
      && $site->lastFailedVerification?->id === $this->failed
      && abs($now->getTimestamp() - $this->since) < self::AWAITED_SECONDS;
  }

  /**
   * Returns what the CMS keeps of the check.
   *
   * @return array{since: int, finished: string|null, failed: string|null}
   *   The check, for fromArray() to read back.
   */
  public function toArray(): array {
    return ['since' => $this->since, 'finished' => $this->finished, 'failed' => $this->failed];
  }

  /**
   * Reads back what the CMS kept.
   *
   * @param array<array-key, mixed> $kept
   *   What toArray() gave.
   *
   * @return self|null
   *   The check. NULL when this version of the core did not keep it.
   */
  public static function fromArray(array $kept): ?self {
    $since = $kept['since'] ?? NULL;
    $finished = $kept['finished'] ?? NULL;
    $failed = $kept['failed'] ?? NULL;

    return is_int($since)
      ? new self($since, is_string($finished) ? $finished : NULL, is_string($failed) ? $failed : NULL)
      : NULL;
  }

}
