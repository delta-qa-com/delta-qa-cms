<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Exception;

use DeltaQa\Cms\Core\Failure\FailureKind;

/**
 * An access the site no longer uses stays open at Delta-QA.
 *
 * It expires there without being used, unless a person withdraws it first. The
 * cause says why the extension could not.
 */
final class AccessNotWithdrawnException extends DeltaQaException {

  /**
   * Constructs a new AccessNotWithdrawnException object.
   *
   * @param \DeltaQa\Cms\Core\Exception\DeltaQaException $cause
   *   Why the access could not be withdrawn.
   */
  public function __construct(private readonly DeltaQaException $cause) {
    parent::__construct('The access this site no longer uses could not be withdrawn: withdraw it in Delta-QA', 0, $cause);
  }

  /**
   * {@inheritdoc}
   */
  public function kind(): FailureKind {
    return $this->cause->kind();
  }

}
