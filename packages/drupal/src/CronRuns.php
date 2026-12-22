<?php

declare(strict_types=1);

namespace Drupal\delta_qa;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Lock\LockBackendInterface;
use Drupal\Core\State\StateInterface;
use Drupal\delta_qa\CmsCore\ClockInterface;
use Drupal\delta_qa\CmsCore\Link\SiteAddress;

/**
 * The runs of cron, that tells the updates: whether, where and how it runs.
 *
 * The module acts for a site only at the address it was connected at: a cron
 * run with Drush without its --uri, or a crontab that calls localhost, tells
 * no update. Nor does one that finds an obstacle the pages do not, or that does
 * not reach its end. The admin says it, or no one would know.
 */
final class CronRuns {

  /**
   * The last run of cron at each address and with each obstacle.
   *
   * The latest is at the end.
   */
  public const KEY = 'delta_qa.cron';

  /**
   * How many runs too old are kept: visitors run cron at any address they open.
   */
  private const TOO_OLD = 20;

  public function __construct(
    private readonly StateInterface $state,
    private readonly ConfigFactoryInterface $config,
    private readonly DrupalSite $site,
    private readonly ClockInterface $clock,
    private readonly LockBackendInterface $lock,
  ) {
  }

  /**
   * Notes this run of cron.
   *
   * A recent one is never forgotten: it may be the one that tells the updates.
   *
   * @param \Drupal\delta_qa\Obstacle|null $obstacle
   *   What stops it: Obstacle::Unfinished until its end; NULL once there.
   */
  public function note(?Obstacle $obstacle): void {
    $address = $this->site->address();
    // Whatever is noted next at its address takes the place of a run that was
    // not finished.
    $replaced = [$obstacle?->value, Obstacle::Unfinished->value];
    $runs = array_filter($this->runs(), static fn (array $run): bool => $run['address'] !== $address || !in_array($run['obstacle'], $replaced, TRUE));
    $tooOld = array_filter($runs, fn (array $run): bool => !$this->isRecent($run['at']));
    $runs = array_diff_key($runs, array_slice($tooOld, 0, -self::TOO_OLD, TRUE));
    $runs[] = ['address' => $address, 'obstacle' => $obstacle?->value, 'at' => $this->clock->now()->getTimestamp()];
    $this->state->set(self::KEY, array_values($runs));
  }

  /**
   * Forgets the runs noted until now: none told the site just connected.
   */
  public function forget(): void {
    $this->state->delete(self::KEY);
  }

  /**
   * The address cron runs at, when it is not the one of this page.
   *
   * @return string|null
   *   NULL as long as a run told the updates of this site recently, wherever
   *   the others run.
   */
  public function elsewhere(): ?string {
    $latest = $this->latestInVain();
    return $latest === NULL || $this->isHere($latest['address']) ? NULL : $latest['address'];
  }

  /**
   * What stops the module where cron runs, at the address of this page.
   *
   * @return \Drupal\delta_qa\Obstacle|null
   *   NULL as long as a run told the updates of this site recently, whatever
   *   stops the others.
   */
  public function obstacle(): ?Obstacle {
    $latest = $this->latestInVain();
    $obstacle = $latest !== NULL && $this->isHere($latest['address']) ? Obstacle::tryFrom($latest['obstacle'] ?? '') : NULL;
    // Cron holds its lock while it runs: the run may still reach its end.
    return $obstacle === Obstacle::Unfinished && !$this->lock->lockMayBeAvailable('cron') ? NULL : $obstacle;
  }

  /**
   * When cron last ran where it tells the updates of this site.
   *
   * That is at the address of this page, and with no obstacle: 0 when it is not
   * known.
   */
  public function lastInEffect(): int {
    $told = array_filter($this->runs(), fn (array $run): bool => $run['obstacle'] === NULL && $this->isHere($run['address']));
    return max([0, ...array_column($told, 'at')]);
  }

  /**
   * When cron ran last, wherever it runs, if that is too long ago.
   *
   * @return int|null
   *   NULL when it ran recently: Drupal notes it at the end of the run only,
   *   that another module may stop once the updates are told.
   */
  public function lateSince(): ?int {
    $last = $this->state->get('system.cron_last') ?? $this->state->get('install_time');
    $recent = array_filter($this->runs(), fn (array $run): bool => $this->isRecent($run['at']));
    return $recent === [] && is_numeric($last) && !$this->isRecent((int) $last) ? (int) $last : NULL;
  }

  /**
   * The latest run, unless one told the updates of this site recently.
   *
   * @return array{address: string, obstacle: string|null, at: int}|null
   *   The run; NULL when the updates are told, or when cron never ran.
   */
  private function latestInVain(): ?array {
    $runs = $this->runs();
    return $this->isRecent($this->lastInEffect()) ? NULL : array_pop($runs);
  }

  /**
   * Whether this address is the one of this page.
   */
  private function isHere(string $address): bool {
    return SiteAddress::fingerprint($address) === SiteAddress::fingerprint($this->site->address());
  }

  /**
   * Whether cron ran recently, as the status report of Drupal judges it.
   *
   * A clock put back leaves in the future what was noted before: no one knows
   * when that was.
   */
  private function isRecent(int $at): bool {
    $recent = $this->config->get('system.cron')->get('threshold.requirements_warning');
    return abs($this->clock->now()->getTimestamp() - $at) <= (is_numeric($recent) ? (int) $recent : 0);
  }

  /**
   * The runs kept.
   *
   * @return list<array{address: string, obstacle: string|null, at: int}>
   *   The address each ran at, what stopped the module there, and when.
   */
  private function runs(): array {
    $runs = [];
    $kept = $this->state->get(self::KEY);
    foreach (is_array($kept) ? $kept : [] as $run) {
      if (is_array($run) && is_string($run['address'] ?? NULL) && is_int($run['at'] ?? NULL)) {
        $obstacle = $run['obstacle'] ?? NULL;
        $runs[] = [
          'address' => $run['address'],
          'obstacle' => is_string($obstacle) ? $obstacle : NULL,
          'at' => $run['at'],
        ];
      }
    }
    return $runs;
  }

}
