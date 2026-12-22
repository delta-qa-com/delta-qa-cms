<?php

declare(strict_types=1);

namespace Drupal\delta_qa\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Drupal\delta_qa\AdminDisplay;
use Drupal\delta_qa\CronRuns;
use Drupal\delta_qa\DeltaQa;
use Drupal\delta_qa\Obstacle;
use Drupal\delta_qa\OngoingUpdate;
use Drupal\delta_qa\PendingJudgement;
use Drupal\delta_qa\StatusReport;

/**
 * The hooks of Delta-QA Safe Updates.
 *
 * Drupal 11.1 and later call these methods; Drupal 10 calls the functions of
 * delta_qa.module and delta_qa.install, which hand over to them.
 */
final class DeltaQaHooks {

  use StringTranslationTrait;

  public function __construct(
    private readonly DeltaQa $deltaQa,
    private readonly CronRuns $cron,
    private readonly OngoingUpdate $update,
    private readonly PendingJudgement $judgement,
    private readonly AdminDisplay $display,
    private readonly StatusReport $report,
  ) {
  }

  /**
   * Implements hook_cron().
   *
   * The updates are told from here only, by the versions they changed: whatever
   * made them, once they are over.
   */
  #[Hook('cron')]
  public function cron(): void {
    // Until its end, this run is one that does not reach it.
    $this->cron->note(Obstacle::here() ?? Obstacle::Unfinished);
    $extension = $this->deltaQa->extension();
    if ($extension === NULL || !$this->deltaQa->readsTheLink()) {
      return;
    }
    if ($extension->link->linked() !== NULL) {
      $this->update->note();
      // What Delta-QA cannot take now is told again by a next run: nothing else
      // is asked of it meanwhile.
      if ($extension->updates->report() === NULL) {
        $extension->link->declareIfChanged();
        $this->judgement->refreshIfStale();
      }
    }
    $this->cron->note(NULL);
  }

  /**
   * Implements hook_page_top().
   */
  #[Hook('page_top')]
  public function pageTop(): void {
    $this->display->warn();
  }

  /**
   * Implements hook_toolbar().
   */
  #[Hook('toolbar')]
  public function toolbar(): array {
    return $this->display->toolbar();
  }

  /**
   * Implements hook_navigation_content_top().
   */
  #[Hook('navigation_content_top')]
  public function navigationContentTop(): array {
    return $this->display->navigation();
  }

  /**
   * Implements hook_runtime_requirements().
   */
  #[Hook('runtime_requirements')]
  public function runtimeRequirements(): array {
    return $this->report->requirements();
  }

  /**
   * Implements hook_help().
   */
  #[Hook('help')]
  public function help(string $route_name): ?string {
    if ($route_name !== 'help.page.delta_qa') {
      return NULL;
    }
    return '<h2>' . $this->t('About') . '</h2>'
      . '<p>' . $this->t('After each update of Drupal, a module or your theme, Delta-QA takes screenshots of your main pages and shows you what changed.') . '</p>'
      . '<h2>' . $this->t('Uses') . '</h2><dl>'
      . '<dt>' . $this->t('Connect this site to Delta-QA') . '</dt>'
      . '<dd>' . $this->t('On the <a href=":page">Delta-QA page</a>, choose "Connect to Delta-QA": a window opens, where you sign in or create your free account.', [':page' => Url::fromRoute('delta_qa.settings')->toString()]) . '</dd>'
      . '<dt>' . $this->t('Report the updates') . '</dt>'
      . '<dd>' . $this->t('Updates are reported by cron, however they are made. Cron must run at the address of this site: with Drush, add --uri and this address.') . '</dd>'
      . '</dl>';
  }

}
