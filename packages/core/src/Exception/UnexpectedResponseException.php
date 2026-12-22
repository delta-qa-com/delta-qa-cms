<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Exception;

use DeltaQa\Cms\Core\Failure\FailureKind;

/**
 * An answer arrived that the contract does not describe.
 *
 * It has a status the contract does not list, a body that is not the expected
 * JSON, or a mandatory field that is missing or of another type. Something else
 * answered in place of Delta-QA, a proxy or a maintenance page: it refused
 * nothing, and the same call may succeed later.
 */
final class UnexpectedResponseException extends DeltaQaException {

  public function __construct(string $message, public readonly int $status, ?\Throwable $previous = NULL) {
    parent::__construct($message, 0, $previous);
  }

  /**
   * {@inheritdoc}
   */
  public function kind(): FailureKind {
    return FailureKind::Passing;
  }

}
