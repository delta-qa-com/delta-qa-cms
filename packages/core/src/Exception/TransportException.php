<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Exception;

use DeltaQa\Cms\Core\Failure\FailureKind;

/**
 * No answer arrived.
 *
 * The transport of the CMS raises it, and keeps the failure of its client as
 * the cause.
 */
final class TransportException extends DeltaQaException {

  /**
   * {@inheritdoc}
   */
  public function kind(): FailureKind {
    return FailureKind::Passing;
  }

}
