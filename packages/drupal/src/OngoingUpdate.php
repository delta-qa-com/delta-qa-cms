<?php

declare(strict_types=1);

namespace Drupal\delta_qa;

use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\State\StateInterface;
use Drupal\Core\Update\UpdateHookRegistry;
use Drupal\Core\Update\UpdateRegistry;
use Drupal\delta_qa\CmsCore\ClockInterface;

/**
 * Whether the site is in the middle of an update.
 *
 * An update ends with its database updates, and out of the maintenance mode:
 * before, visitors do not see the pages it leaves.
 */
final class OngoingUpdate {

  /**
   * Since when cron finds the site in the middle of an update.
   */
  public const KEY = 'delta_qa.update_seen';

  /**
   * How long an update may take before anyone is told that it does not end.
   */
  private const SOON_SECONDS = 7200;

  public function __construct(
    private readonly StateInterface $state,
    private readonly ModuleHandlerInterface $modules,
    private readonly UpdateHookRegistry $updates,
    private readonly UpdateRegistry $postUpdates,
    private readonly ClockInterface $clock,
  ) {
  }

  /**
   * Whether the site is in maintenance mode, or its database waits.
   */
  public function isUnderWay(): bool {
    return $this->isInMaintenance() || $this->databaseWaits();
  }

  /**
   * Whether the site is in maintenance mode: visitors only see its page.
   */
  public function isInMaintenance(): bool {
    return (bool) $this->state->get('system.maintenance_mode');
  }

  /**
   * Cron looks whether the site is in the middle of an update.
   */
  public function note(): void {
    $seen = $this->state->get(self::KEY);
    if (!$this->isUnderWay()) {
      if ($seen !== NULL) {
        $this->state->delete(self::KEY);
      }
    }
    elseif (!is_int($seen) || $seen > $this->clock->now()->getTimestamp()) {
      $this->state->set(self::KEY, $this->clock->now()->getTimestamp());
    }
  }

  /**
   * Since when an update has been waiting for its end, if that is too long.
   *
   * @return int|null
   *   NULL when none does. Only an update cron has seen for long is looked at
   *   again: the pages that ask it stay fast.
   */
  public function lateSince(): ?int {
    $seen = $this->state->get(self::KEY);
    return is_int($seen) && $this->clock->now()->getTimestamp() - $seen >= self::SOON_SECONDS && $this->isUnderWay() ? $seen : NULL;
  }

  /**
   * Whether database updates are to run, as the status report of Drupal says.
   */
  private function databaseWaits(): bool {
    $modules = array_keys($this->modules->getModuleList());
    foreach ($modules as $module) {
      $this->modules->loadInclude($module, 'install');
    }
    foreach ($modules as $module) {
      $updates = $this->updates->getAvailableUpdates($module);
      if ($updates !== [] && max($updates) > $this->updates->getInstalledVersion($module)) {
        return TRUE;
      }
    }
    return $this->postUpdates->getPendingUpdateFunctions() !== [];
  }

}
