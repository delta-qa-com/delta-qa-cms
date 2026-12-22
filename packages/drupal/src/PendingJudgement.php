<?php

declare(strict_types=1);

namespace Drupal\delta_qa;

use Drupal\Core\State\StateInterface;
use Drupal\delta_qa\CmsCore\ClockInterface;
use Drupal\delta_qa\CmsCore\Link\Judgement;

/**
 * The last check of the site, while it waits for a person's judgement.
 *
 * No page of the admin calls Delta-QA: the pages say what was read last. It is
 * read again when it is older than FRESH_SECONDS, once a page of the admin is
 * sent and at each cron. The admin so says it at most two minutes and one page
 * late, and stops as late once the judgement is given in Delta-QA.
 *
 * With PHP-FPM, the browser has left by then. Another server keeps it waiting
 * for the end of that call: after a failure, Delta-QA is left alone for longer.
 */
final class PendingJudgement {

  /**
   * When the site is to be read next from here.
   */
  public const KEY = 'delta_qa.next_read';

  private const FRESH_SECONDS = 120;

  private const AFTER_FAILURE_SECONDS = 900;

  public function __construct(
    private readonly DeltaQa $deltaQa,
    private readonly StateInterface $state,
    private readonly ClockInterface $clock,
  ) {
  }

  /**
   * The last check read, while it waits for a judgement.
   */
  public function read(): ?Judgement {
    return $this->deltaQa->extension()?->link->judgement();
  }

  /**
   * Reads the site again at Delta-QA when it was read long ago.
   */
  public function refreshIfStale(): void {
    $link = $this->deltaQa->extension()?->link;
    if ($link?->linked() === NULL) {
      return;
    }
    $now = $this->clock->now()->getTimestamp();
    $next = $this->state->get(self::KEY);
    // A clock put back leaves too far in the future what was noted before.
    if (is_int($next) && $next > $now && $next <= $now + self::AFTER_FAILURE_SECONDS) {
      return;
    }
    // Noted first, as if it failed: the pages sent meanwhile do not read it.
    $this->state->set(self::KEY, $now + self::AFTER_FAILURE_SECONDS);
    if ($link->refresh()) {
      $this->state->set(self::KEY, $now + self::FRESH_SECONDS);
    }
  }

}
