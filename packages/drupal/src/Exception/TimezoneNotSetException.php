<?php

declare(strict_types=1);

namespace Drupal\delta_qa\Exception;

use Drupal\delta_qa\CmsCore\Exception\DeltaQaException;
use Drupal\delta_qa\CmsCore\Failure\FailureKind;

/**
 * The site has no default time zone.
 *
 * Delta-QA visits the pages in the time zone of the site: the person chooses
 * one in Regional settings.
 */
final class TimezoneNotSetException extends DeltaQaException {

  /**
   * {@inheritdoc}
   */
  public function kind(): FailureKind {
    return FailureKind::Refused;
  }

}
