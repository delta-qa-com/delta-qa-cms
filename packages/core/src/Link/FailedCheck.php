<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Link;

use DeltaQa\Cms\Core\Model\Site;

/**
 * The latest check of a site, when it could not finish.
 *
 * The admin says it where the site is updated, until another check is launched.
 */
final class FailedCheck {

  /**
   * Constructs a new FailedCheck object.
   *
   * @param string $code
   *   Why the check could not finish.
   * @param string|null $ticket
   *   What the support asks for. NULL without one.
   * @param string|null $after
   *   The last check that finished before it, NULL when none did. Checks that
   *   fail in a row share it; the one that fails once a check has finished does
   *   not.
   */
  private function __construct(
    public readonly string $code,
    public readonly ?string $ticket,
    public readonly ?string $after,
  ) {
  }

  /**
   * Returns the latest check of a site, when it could not finish.
   *
   * @param \DeltaQa\Cms\Core\Model\Site $site
   *   The site, as it has just been read.
   *
   * @return self|null
   *   The check. NULL when the latest one finished, or when a person cancelled
   *   it.
   */
  public static function of(Site $site): ?self {
    $failed = $site->lastFailedVerification;

    return $failed?->code === NULL ? NULL : new self($failed->code, $failed->ticket, $site->lastVerification?->id);
  }

  /**
   * Returns what the CMS keeps of the check.
   *
   * @return array{code: string, ticket: string|null, after: string|null}
   *   The check, for fromArray() to read back.
   */
  public function toArray(): array {
    return ['code' => $this->code, 'ticket' => $this->ticket, 'after' => $this->after];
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
    $code = $kept['code'] ?? NULL;
    $ticket = $kept['ticket'] ?? NULL;
    $after = $kept['after'] ?? NULL;

    return is_string($code)
      ? new self($code, is_string($ticket) ? $ticket : NULL, is_string($after) ? $after : NULL)
      : NULL;
  }

}
