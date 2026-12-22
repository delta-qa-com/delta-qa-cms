<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Exception;

use DeltaQa\Cms\Core\Failure\FailureKind;
use DeltaQa\Cms\Core\Link\Unlinked;

/**
 * The connection a person gave the site opens nothing any more.
 *
 * It was withdrawn or has expired at Delta-QA, or can no longer be read here. A
 * person connects the site again.
 */
final class ConnectionLostException extends DeltaQaException {

  public function __construct(string $message, public readonly Unlinked $reason, ?\Throwable $previous = NULL) {
    parent::__construct($message, 0, $previous);
  }

  /**
   * {@inheritdoc}
   */
  public function kind(): FailureKind {
    return FailureKind::Unlinked;
  }

}
