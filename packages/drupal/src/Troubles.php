<?php

declare(strict_types=1);

namespace Drupal\delta_qa;

use Drupal\Core\Messenger\MessengerInterface;
use Drupal\delta_qa\CmsCore\Updates\UpdateReporter;

/**
 * What keeps the site from being checked after its updates.
 *
 * Whoever counts on Delta-QA must learn it before a visitor does.
 */
final class Troubles {

  public function __construct(
    private readonly DeltaQa $deltaQa,
    private readonly DrupalSite $site,
    private readonly CronRuns $cron,
    private readonly OngoingUpdate $update,
    private readonly Messages $messages,
  ) {
  }

  /**
   * All that keeps the site from being checked, the first to say first.
   *
   * @return array<string, \Drupal\Component\Render\MarkupInterface>
   *   The sentence of each reason that holds, by its name: it tells the reason
   *   from another, and from the same one solved then back. Nothing on a site
   *   that was never connected.
   */
  public function reasons(): array {
    $extension = $this->deltaQa->extension();
    if ($extension === NULL) {
      return $this->ofTheModule();
    }
    $unlinked = $this->messages->unlinked($extension->link);
    if ($unlinked !== NULL) {
      return ["unlinked {$extension->link->unlinkedMark()}" => $unlinked];
    }
    if ($extension->link->linked() === NULL) {
      return [];
    }
    $refused = $extension->updates->refused();
    $failed = $extension->link->failedCheck();
    $late = $extension->updates->late();
    $update = $this->update->lateSince();
    $reasons = [];
    if ($refused !== NULL) {
      $reasons["refused {$refused->failure->code} $refused->since"] = $this->messages->refused($refused);
    }
    if ($failed !== NULL) {
      $reasons["failed $failed->code after $failed->after"] = $this->messages->failedCheck($failed->code, $failed->ticket);
    }
    if ($late !== NULL) {
      $reasons["waiting {$late->failure->kind->value} $late->since"] = $this->messages->waiting($late);
    }
    if ($update !== NULL) {
      $reasons["update $update"] = $this->messages->updateUnderWay();
    }
    return $reasons + $this->ofCron();
  }

  /**
   * What stops the whole module on this site.
   *
   * @return array<string, \Drupal\Component\Render\MarkupInterface>
   *   Its sentence, by its name; nothing when DeltaQa::extension() gives the
   *   core.
   */
  public function ofTheModule(): array {
    $obstacle = Obstacle::here();
    return $obstacle === NULL ? [] : [$obstacle->value => $this->messages->obstacle($obstacle)];
  }

  /**
   * The updates no check followed yet, and what keeps the next from being told.
   *
   * @param \Drupal\delta_qa\CmsCore\Updates\UpdateReporter $updates
   *   What tells the updates of the site.
   *
   * @return array<'error'|'warning', list<\Drupal\Component\Render\MarkupInterface>>
   *   The sentences, by the type of message Drupal gives them.
   */
  public function ofTheUpdates(UpdateReporter $updates): array {
    $refused = $updates->refused();
    $waiting = $updates->waiting();
    return array_filter([
      MessengerInterface::TYPE_ERROR => $refused === NULL ? [] : [$this->messages->refused($refused)],
      MessengerInterface::TYPE_WARNING => array_values(array_filter([
        $waiting === NULL ? NULL : $this->messages->waiting($waiting),
        array_values($this->ofCron())[0] ?? NULL,
        $this->update->isUnderWay() ? $this->messages->updateUnderWay() : NULL,
      ])),
    ]);
  }

  /**
   * Why cron does not tell the updates of the site.
   *
   * @return array<string, \Drupal\Component\Render\MarkupInterface>
   *   The sentence of each reason, by its name: neither where cron runs nor how
   *   often it changes its address makes another reason.
   */
  private function ofCron(): array {
    $elsewhere = $this->cron->elsewhere();
    $obstacle = $this->cron->obstacle();
    $late = $this->cron->lateSince();
    $reasons = [];
    if ($elsewhere !== NULL) {
      $reasons["cron elsewhere {$this->cron->lastInEffect()}"] = $this->messages->cronElsewhere($elsewhere, $this->site->address());
    }
    if ($obstacle !== NULL) {
      $reasons["cron $obstacle->value {$this->cron->lastInEffect()}"] = $this->messages->cronStopped($obstacle);
    }
    if ($late !== NULL) {
      $reasons["cron late $late"] = $this->messages->cronLate();
    }
    return $reasons;
  }

}
