<?php

declare(strict_types=1);

namespace Drupal\delta_qa;

use Drupal\Core\State\StateInterface;
use Drupal\delta_qa\CmsCore\Link\Kept;
use Drupal\delta_qa\CmsCore\Link\MemoryInterface;
use Drupal\delta_qa\CmsCore\Link\Unlinked;
use Drupal\delta_qa\CmsCore\OAuth\ConnectionStoreInterface;
use Psr\Log\LoggerInterface;

/**
 * The uninstallation: the site leaves Delta-QA, the module forgets everything.
 *
 * The access of the site is withdrawn. Drupal gives an uninstallation no way to
 * be cancelled: an access that cannot be withdrawn never keeps the module in
 * place. The log of the site says so; at Delta-QA, the access expires unused.
 */
final class Uninstallation {

  /**
   * What the module keeps in the state, besides what the core of it does.
   */
  private const KEYS = [AutomaticUpdates::KEY, CronRuns::KEY, OngoingUpdate::KEY, PendingJudgement::KEY];

  public function __construct(
    private readonly DeltaQa $deltaQa,
    private readonly ConnectionStoreInterface $connections,
    private readonly MemoryInterface $memory,
    private readonly StateInterface $state,
    private readonly LoggerInterface $logger,
  ) {
  }

  /**
   * Withdraws the access, then deletes the state.
   */
  public function run(): void {
    $link = $this->deltaQa->extension()?->link;
    if ($link === NULL) {
      if ($this->memory->read(Kept::Site) !== NULL) {
        $this->logger->warning('Delta-QA Safe Updates is uninstalled, but it could not work on this site: the address of Delta-QA in settings.php (delta_qa_app_url) is not a web address, or PHP has no sodium extension. The access of this site was not withdrawn. If this is the connected site, withdraw it in Delta-QA.');
      }
      $this->connections->forget();
      foreach (Kept::cases() as $kept) {
        $this->memory->forget($kept);
      }
    }
    else {
      $left = $link->disconnect();
      if ($left === Unlinked::AddressChanged) {
        $this->logger->notice('Delta-QA Safe Updates is uninstalled at another address than the one this site was connected at: the access of the site at Delta-QA was not withdrawn. If this is the connected site, withdraw it in Delta-QA; with Drush, --uri names the address of the site.');
      }
      elseif ($left !== NULL) {
        $this->logger->warning('Delta-QA Safe Updates is uninstalled, but the secret key of this site (hash_salt in settings.php) changed since it was connected: its access could not be withdrawn. Withdraw it in Delta-QA.');
      }
    }
    $this->state->deleteMultiple(self::KEYS);
  }

}
