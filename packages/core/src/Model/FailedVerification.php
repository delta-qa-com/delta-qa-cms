<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Model;

use DeltaQa\Cms\Core\Json\JsonObject;

/**
 * The latest check of a site, when it could not finish.
 *
 * No other check has finished since.
 */
final class FailedVerification {

  /**
   * Constructs a new FailedVerification object.
   *
   * @param string $id
   *   The check at Delta-QA.
   * @param \DateTimeImmutable $launchedAt
   *   When it was launched.
   * @param string|null $code
   *   Why it could not finish. NULL when it was cancelled.
   * @param string|null $ticket
   *   What the support asks for. NULL without one.
   */
  public function __construct(
    public readonly string $id,
    public readonly \DateTimeImmutable $launchedAt,
    public readonly ?string $code,
    public readonly ?string $ticket,
  ) {
  }

  /**
   * Reads what Delta-QA answered.
   *
   * @internal
   */
  public static function fromJson(JsonObject $json): self {
    return new self(
      $json->string('id'),
      $json->dateTime('launchedAt'),
      $json->optionalString('code'),
      $json->optionalString('ticket'),
    );
  }

}
