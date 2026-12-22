<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Exception;

use DeltaQa\Cms\Core\Failure\FailureKind;

/**
 * The browser came back with an answer to another authorization.
 *
 * Its state or its issuer is not the one of the authorization this site
 * started, or it carries no code. Nothing is exchanged.
 */
final class AuthorizationResponseException extends DeltaQaException {

  /**
   * {@inheritdoc}
   */
  public function kind(): FailureKind {
    return FailureKind::Refused;
  }

}
