<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Model;

use DeltaQa\Cms\Core\Json\JsonObject;

/**
 * The last finished check of a site.
 */
final class Verification {

  /**
   * Constructs a new Verification object.
   *
   * @param string $id
   *   The check at Delta-QA.
   * @param \DateTimeImmutable $completedAt
   *   When it finished.
   * @param int $pendingPages
   *   Its pages that wait for a judgement: no one has judged their differences
   *   yet.
   * @param string $url
   *   Where a person opens it in Delta-QA.
   * @param list<string> $launches
   *   The updates that launched it, in the order received: one line each, as
   *   their extension named it. Empty when only "Check now" launched it.
   */
  public function __construct(
    public readonly string $id,
    public readonly \DateTimeImmutable $completedAt,
    public readonly int $pendingPages,
    public readonly string $url,
    public readonly array $launches,
  ) {
  }

  /**
   * Reads what Delta-QA answered.
   *
   * @internal
   */
  public static function fromJson(JsonObject $json): self {
    return new self($json->string('id'), $json->dateTime('completedAt'), $json->int('pendingPages'), $json->webAddress('url'), $json->stringList('launches'));
  }

  /**
   * Whether the check waits for a person's judgement.
   *
   * It is what the notice of the admin shows.
   */
  public function isPending(): bool {
    return $this->pendingPages > 0;
  }

  /**
   * Whether an update that launched the check moved this software.
   *
   * The two versions are to be the same.
   */
  public function names(UpdateItem $item): bool {
    foreach ($this->launches as $launch) {
      if (str_contains(', ' . $launch . ', ', ', ' . $item->named() . ', ')) {
        return TRUE;
      }
    }

    return FALSE;
  }

}
