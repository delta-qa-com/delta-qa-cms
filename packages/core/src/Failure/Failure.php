<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Failure;

use DeltaQa\Cms\Core\Exception\ApiException;
use DeltaQa\Cms\Core\Exception\DeltaQaException;
use DeltaQa\Cms\Core\Exception\OAuthErrorException;

/**
 * A failure as facts, never as a sentence.
 *
 * A deferred task of the CMS keeps it. The page of the extension says it later,
 * in the language of the person who reads.
 */
final class Failure {

  /**
   * Constructs a new Failure object.
   *
   * @param \DeltaQa\Cms\Core\Failure\FailureKind $kind
   *   What the failure asks for.
   * @param string|null $code
   *   The code Delta-QA answered. NULL when it answered none.
   * @param string|null $ticket
   *   What the support asks for. NULL without one.
   */
  public function __construct(
    public readonly FailureKind $kind,
    public readonly ?string $code = NULL,
    public readonly ?string $ticket = NULL,
  ) {
  }

  /**
   * Returns the facts of an exception.
   */
  public static function of(DeltaQaException $failure): self {
    return match (TRUE) {
      $failure instanceof ApiException => new self($failure->kind(), $failure->errorCode, $failure->ticket),
      $failure instanceof OAuthErrorException => new self($failure->kind(), $failure->error),
      default => new self($failure->kind()),
    };
  }

  /**
   * Returns what the CMS keeps of the failure.
   *
   * @return array{kind: string, code: string|null, ticket: string|null}
   *   The facts, for fromArray() to read back.
   */
  public function toArray(): array {
    return ['kind' => $this->kind->value, 'code' => $this->code, 'ticket' => $this->ticket];
  }

  /**
   * Reads back what the CMS kept.
   *
   * @param array<array-key, mixed> $kept
   *   What toArray() gave.
   *
   * @return self|null
   *   The failure. NULL when this version of the core did not keep it.
   */
  public static function fromArray(array $kept): ?self {
    $kind = is_string($kept['kind'] ?? NULL) ? FailureKind::tryFrom($kept['kind']) : NULL;
    $code = $kept['code'] ?? NULL;
    $ticket = $kept['ticket'] ?? NULL;

    return $kind === NULL ? NULL : new self($kind, is_string($code) ? $code : NULL, is_string($ticket) ? $ticket : NULL);
  }

}
