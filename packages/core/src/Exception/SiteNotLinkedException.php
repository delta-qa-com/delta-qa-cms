<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Exception;

use DeltaQa\Cms\Core\Failure\FailureKind;

/**
 * The site is not linked to Delta-QA, and nothing was asked of it.
 *
 * No one connected the site, or it is no longer connected.
 */
final class SiteNotLinkedException extends DeltaQaException {

  /**
   * {@inheritdoc}
   */
  public function kind(): FailureKind {
    return FailureKind::Unlinked;
  }

}
