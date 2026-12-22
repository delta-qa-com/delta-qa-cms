<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Exception;

use DeltaQa\Cms\Core\Failure\FailureKind;

/**
 * Every failure the core raises.
 *
 * Its message never holds a token, a key or a PKCE verifier.
 */
abstract class DeltaQaException extends \RuntimeException {

  /**
   * Returns what the failure asks for.
   *
   * It is to wait, to connect again, to give the access back, or nothing.
   */
  abstract public function kind(): FailureKind;

}
