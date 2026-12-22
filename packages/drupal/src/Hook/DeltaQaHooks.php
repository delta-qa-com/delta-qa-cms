<?php

declare(strict_types=1);

namespace Drupal\delta_qa\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\delta_qa\AdminDisplay;
use Drupal\delta_qa\PendingJudgement;
use Drupal\delta_qa\UpdateWatch;

/**
 * The hooks of Delta-QA Safe Updates, each handing over to a service.
 *
 * Drupal 11.1 and later call these methods; Drupal 10 calls the functions of
 * delta_qa.module, which hand over to them.
 */
final class DeltaQaHooks {

  public function __construct(
    private readonly UpdateWatch $updates,
    private readonly PendingJudgement $judgement,
    private readonly AdminDisplay $display,
  ) {}

  /**
   * Implements hook_cron().
   *
   * Sees an update made by Composer or by Automatic Updates, and plans it for
   * the queue of the module, which cron empties next. Reads the last
   * verification again when it is no longer fresh.
   */
  #[Hook('cron')]
  public function cron(): void {
    $this->updates->check();
    $this->judgement->refreshIfStale();
  }

  /**
   * Implements hook_page_top().
   *
   * @phpstan-param array<string, mixed> $page_top
   */
  #[Hook('page_top')]
  public function pageTop(array &$page_top): void {
    $this->display->pageTop($page_top);
  }

  /**
   * Implements hook_toolbar().
   *
   * @phpstan-return array<string, mixed>
   */
  #[Hook('toolbar')]
  public function toolbar(): array {
    return $this->display->toolbar();
  }

}
