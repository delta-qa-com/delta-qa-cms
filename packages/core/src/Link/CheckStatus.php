<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Link;

use DeltaQa\Cms\Core\Model\Site;

/**
 * Where the last check of a site stands.
 *
 * It is what the page of the extension says first.
 */
enum CheckStatus: string {

  // Launched from here, its result not read yet.
  case UnderWay = 'under_way';

  // The latest check could not finish, even when an earlier one did.
  case Failed = 'failed';

  // No check has finished yet, and none is awaited.
  case NeverChecked = 'never_checked';

  // The last check found pages that changed, and no one has judged them.
  case ToReview = 'to_review';

  case NothingToReview = 'nothing_to_review';

  /**
   * Returns where the last check stands.
   *
   * @param \DeltaQa\Cms\Core\Model\Site $site
   *   The site, as it has just been read.
   * @param \DeltaQa\Cms\Core\Link\LaunchedCheck|null $launched
   *   The check launched from here. NULL when none is awaited.
   * @param \DateTimeImmutable $now
   *   The present moment.
   *
   * @return self
   *   Its status.
   */
  public static function of(Site $site, ?LaunchedCheck $launched, \DateTimeImmutable $now): self {
    return match (TRUE) {
      $launched !== NULL && $launched->isUnderWay($site, $now) => self::UnderWay,
      $site->lastFailedVerification !== NULL => self::Failed,
      $site->lastVerification === NULL => self::NeverChecked,
      $site->lastVerification->isPending() => self::ToReview,
      default => self::NothingToReview,
    };
  }

}
