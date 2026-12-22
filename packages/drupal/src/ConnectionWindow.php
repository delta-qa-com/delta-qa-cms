<?php

declare(strict_types=1);

namespace Drupal\delta_qa;

use Drupal\Core\Url;
use Drupal\delta_qa\CmsCore\ClockInterface;
use Drupal\delta_qa\CmsCore\Exception\DeltaQaException;
use Drupal\delta_qa\CmsCore\Link\Linking;
use Drupal\delta_qa\CmsCore\OAuth\PendingAuthorization;
use Drupal\delta_qa\Exception\NoAuthorizationUnderWayException;
use Drupal\delta_qa\Exception\ReturnAddressRefusedException;
use Drupal\delta_qa\Exception\SiteInMaintenanceException;
use Drupal\delta_qa\Exception\UnreadableSecretException;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * The window where a person connects the site.
 *
 * What it needs to come back is kept in the session of this person, sealed, and
 * read once.
 */
final class ConnectionWindow {

  /**
   * How long the window may stay open.
   */
  private const OPEN_SECONDS = 900;

  private const KEY = 'delta_qa.pending';

  public function __construct(
    private readonly RequestStack $requests,
    private readonly SecretBox $box,
    private readonly ClockInterface $clock,
    private readonly OngoingUpdate $update,
    private readonly CronRuns $cron,
  ) {
  }

  /**
   * Where the window comes back: a page of the admin of this site.
   */
  public static function returnAddress(): string {
    return Url::fromRoute('delta_qa.return', [], ['absolute' => TRUE])->toString(TRUE)->getGeneratedUrl();
  }

  /**
   * Starts a connection.
   *
   * @param \Drupal\delta_qa\CmsCore\Link\Linking $linking
   *   What links the site.
   *
   * @return string
   *   The address the window opens, at Delta-QA.
   *
   * @throws \Drupal\delta_qa\Exception\ReturnAddressRefusedException
   *   When the admin cannot receive the return: see ReturnAddressPolicy.
   * @throws \Drupal\delta_qa\Exception\SiteInMaintenanceException
   *   When visitors only see the maintenance page.
   * @throws \Drupal\delta_qa\CmsCore\Exception\DeltaQaException
   */
  public function open(Linking $linking): string {
    $return = self::returnAddress();
    if (!ReturnAddressPolicy::accepts($return)) {
      throw new ReturnAddressRefusedException('The admin of this site is not served in https: ' . $return);
    }
    $this->assertVisitorsSeeTheSite();
    $pending = $linking->authorize($return);
    $this->requests->getSession()->set(self::KEY, [
      'until' => $this->clock->now()->getTimestamp() + self::OPEN_SECONDS,
      'sealed' => $this->box->seal($pending->toArray()),
    ]);
    return $pending->authorizationUrl;
  }

  /**
   * Reads the return of the window, and links the site.
   *
   * @param \Drupal\delta_qa\CmsCore\Link\Linking $linking
   *   What links the site.
   * @param array<array-key, mixed> $query
   *   The query of the return address, as it was received.
   *
   * @return \Drupal\delta_qa\CmsCore\Exception\DeltaQaException|null
   *   Why the first check could not start, the site being connected all the
   *   same.
   *
   * @throws \Drupal\delta_qa\Exception\SiteInMaintenanceException
   *   When visitors only see the maintenance page.
   * @throws \Drupal\delta_qa\Exception\NoAuthorizationUnderWayException
   *   When this person opened no window, or too long ago.
   * @throws \Drupal\delta_qa\CmsCore\Exception\DeltaQaException
   *   When the site is not connected.
   */
  public function comeBack(Linking $linking, #[\SensitiveParameter] array $query): ?DeltaQaException {
    $this->assertVisitorsSeeTheSite();
    $kept = $this->requests->getSession()->remove(self::KEY);
    $until = is_array($kept) ? $kept['until'] ?? NULL : NULL;
    if (!is_array($kept) || !is_int($until) || $until < $this->clock->now()->getTimestamp()) {
      throw new NoAuthorizationUnderWayException('No connection under way for this person');
    }
    try {
      $pending = PendingAuthorization::fromArray($this->box->open($kept['sealed'] ?? NULL));
    }
    catch (UnreadableSecretException | \InvalidArgumentException $unreadable) {
      throw new NoAuthorizationUnderWayException('The connection under way cannot be read', 0, $unreadable);
    }
    $notChecked = $linking->connect($pending, $query);
    $this->cron->forget();
    return $notChecked;
  }

  /**
   * A site is connected while visitors see it: its first check starts at once.
   *
   * Without that check, its first update would be compared with nothing.
   *
   * @throws \Drupal\delta_qa\Exception\SiteInMaintenanceException
   */
  private function assertVisitorsSeeTheSite(): void {
    if ($this->update->isInMaintenance()) {
      throw new SiteInMaintenanceException('This site is in maintenance mode');
    }
  }

}
