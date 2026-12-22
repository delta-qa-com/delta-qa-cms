<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Updates;

use DeltaQa\Cms\Core\Failure\Failure;
use DeltaQa\Cms\Core\Model\Verification;

/**
 * Updates no check followed yet, and why.
 *
 * Delta-QA could not take them and is told again, or refused them.
 */
final class UntoldUpdates {

  /**
   * The most updates named.
   *
   * A site updates dozens of extensions at once: a sentence does not name them
   * all.
   */
  private const NAMED = 5;

  /**
   * Constructs a new UntoldUpdates object.
   *
   * @param list<string> $names
   *   The latest ones, each named as "WooCommerce 9.4 → 9.5".
   * @param bool $more
   *   Whether there are others.
   * @param \DeltaQa\Cms\Core\Failure\Failure $failure
   *   Why no check followed them.
   * @param int $since
   *   When the first of them could not be told, in seconds since the epoch.
   * @param int|null $retryAt
   *   When they are told again. NULL when Delta-QA refused them.
   * @param string|null $askedAfter
   *   The last check finished when Delta-QA was asked to take them, '' when
   *   there was none. NULL when it was not asked.
   */
  private function __construct(
    public readonly array $names,
    public readonly bool $more,
    public readonly Failure $failure,
    public readonly int $since,
    public readonly ?int $retryAt,
    public readonly ?string $askedAfter,
  ) {
  }

  /**
   * Returns updates Delta-QA is told again.
   *
   * @param list<\DeltaQa\Cms\Core\Updates\Move> $moves
   *   What moved.
   * @param \DeltaQa\Cms\Core\Failure\Failure $failure
   *   Why Delta-QA could not take it.
   * @param int $since
   *   When the first of them could not be told.
   * @param int $retryAt
   *   When they are told again.
   * @param string|null $askedAfter
   *   The last check finished when Delta-QA was asked to take them. NULL when
   *   it was not asked.
   *
   * @return self
   *   The updates.
   */
  public static function waiting(array $moves, Failure $failure, int $since, int $retryAt, ?string $askedAfter): self {
    return self::of(self::named($moves), $failure, $since, $retryAt, $askedAfter);
  }

  /**
   * Returns updates Delta-QA refused.
   *
   * @param list<\DeltaQa\Cms\Core\Updates\Move> $moves
   *   What moved.
   * @param \DeltaQa\Cms\Core\Failure\Failure $failure
   *   Why Delta-QA refused it.
   * @param int $now
   *   The present moment, in seconds since the epoch.
   * @param string $askedAfter
   *   The last check finished when Delta-QA was asked to take them.
   * @param self|null $before
   *   The ones refused before them, that no check followed either.
   *
   * @return self
   *   The updates, those refused before them included.
   */
  public static function refused(array $moves, Failure $failure, int $now, string $askedAfter, ?self $before): self {
    return self::of([...($before->names ?? []), ...self::named($moves)], $failure, $before->since ?? $now, NULL, $askedAfter);
  }

  /**
   * Whether a check finished since Delta-QA was asked to take them.
   *
   * One was launched at Delta-QA, or an answer was lost.
   */
  public function isFollowedBy(?Verification $last): bool {
    return $this->askedAfter !== NULL && $last !== NULL && $last->id !== $this->askedAfter;
  }

  /**
   * Returns what the CMS keeps of the updates.
   *
   * @return array{names: list<string>, more: bool, failure: array{kind: string, code: string|null, ticket: string|null}, since: int, retryAt: int|null, askedAfter: string|null}
   *   The updates, for fromArray() to read back.
   */
  public function toArray(): array {
    return [
      'names' => $this->names,
      'more' => $this->more,
      'failure' => $this->failure->toArray(),
      'since' => $this->since,
      'retryAt' => $this->retryAt,
      'askedAfter' => $this->askedAfter,
    ];
  }

  /**
   * Reads back what the CMS kept.
   *
   * @param array<array-key, mixed> $kept
   *   What toArray() gave.
   *
   * @return self|null
   *   The updates. NULL when this version of the core did not keep them.
   */
  public static function fromArray(array $kept): ?self {
    $names = $kept['names'] ?? NULL;
    $failure = is_array($kept['failure'] ?? NULL) ? Failure::fromArray($kept['failure']) : NULL;
    $since = $kept['since'] ?? NULL;
    $retryAt = $kept['retryAt'] ?? NULL;
    $askedAfter = $kept['askedAfter'] ?? NULL;

    return is_array($names) && $failure !== NULL && is_int($since)
      ? new self(
        array_values(array_filter($names, is_string(...))),
        ($kept['more'] ?? NULL) === TRUE,
        $failure,
        $since,
        is_int($retryAt) ? $retryAt : NULL,
        is_string($askedAfter) ? $askedAfter : NULL,
      )
      : NULL;
  }

  /**
   * Returns updates, the latest of them named.
   *
   * @param list<string> $names
   *   The names of all of them, the latest first.
   * @param \DeltaQa\Cms\Core\Failure\Failure $failure
   *   Why no check followed them.
   * @param int $since
   *   When the first of them could not be told.
   * @param int|null $retryAt
   *   When they are told again. NULL when Delta-QA refused them.
   * @param string|null $askedAfter
   *   The last check finished when Delta-QA was asked to take them. NULL when
   *   it was not asked.
   *
   * @return self
   *   The updates.
   */
  private static function of(array $names, Failure $failure, int $since, ?int $retryAt, ?string $askedAfter): self {
    return new self(array_slice($names, -self::NAMED), count($names) > self::NAMED, $failure, $since, $retryAt, $askedAfter);
  }

  /**
   * Names what moved, as Delta-QA does.
   *
   * @param list<\DeltaQa\Cms\Core\Updates\Move> $moves
   *   What moved.
   *
   * @return list<string>
   *   The names, in the same order.
   */
  private static function named(array $moves): array {
    return array_map(static fn (Move $move): string => $move->item()->named(), $moves);
  }

}
