<?php

declare(strict_types=1);

namespace Drupal\delta_qa;

use Drupal\delta_qa\CmsCore\ClockInterface;
use Drupal\delta_qa\CmsCore\Exception\DeltaQaException;
use Drupal\delta_qa\CmsCore\Exception\ConnectionLostException;
use Drupal\delta_qa\CmsCore\Extension;
use Drupal\delta_qa\CmsCore\Http\HttpTransportInterface;
use Drupal\delta_qa\CmsCore\Link\Kept;
use Drupal\delta_qa\CmsCore\Link\MemoryInterface;
use Drupal\delta_qa\CmsCore\Link\SiteDescriptionInterface;
use Drupal\delta_qa\CmsCore\OAuth\ConnectionStoreInterface;
use Drupal\delta_qa\CmsCore\Updates\SoftwareInventoryInterface;
use Psr\Log\LoggerInterface;

/**
 * What this site does at Delta-QA: the core of the integrations, on Drupal.
 */
final class DeltaQa {

  /**
   * The core, put together the first time it is needed.
   */
  private ?Extension $extension = NULL;

  public function __construct(
    private readonly HttpTransportInterface $transport,
    private readonly ConnectionStoreInterface $connections,
    private readonly MemoryInterface $memory,
    private readonly SiteDescriptionInterface $site,
    private readonly SoftwareInventoryInterface $software,
    private readonly ClockInterface $clock,
    private readonly LoggerInterface $logger,
  ) {
  }

  /**
   * The core of the integrations, on this site.
   *
   * @return \Drupal\delta_qa\CmsCore\Extension|null
   *   NULL where the module cannot work: Troubles::ofTheModule() says why. That
   *   stops the module, never the site.
   */
  public function extension(): ?Extension {
    $endpoint = Obstacle::here() === NULL ? AppUrl::endpoint() : NULL;
    if ($endpoint === NULL) {
      return NULL;
    }
    return $this->extension ??= new Extension(
      $endpoint,
      $this->transport,
      $this->connections,
      $this->memory,
      $this->site,
      $this->software,
      $this->clock,
      $this->log(...),
    );
  }

  /**
   * Whether what the pages kept of the link can be read here.
   *
   * Cron may read other settings than the pages. With another hash_salt, the
   * connection does not open; with another delta_qa_app_url, the site looks as
   * if it was never connected. It is for the pages to judge what is lost.
   */
  public function readsTheLink(): bool {
    $link = $this->extension()?->link;
    if ($link?->linked() === NULL) {
      // A copy, or never connected: anything else kept is a link that these
      // settings hide.
      return $link?->elsewhere() !== NULL || $this->memory->read(Kept::Site) === NULL;
    }
    try {
      $this->connections->load();
      return TRUE;
    }
    catch (ConnectionLostException) {
      return FALSE;
    }
  }

  /**
   * Writes a failure no one is there to read in the log of the site.
   */
  private function log(DeltaQaException $failure): void {
    $cause = $failure->getPrevious();
    $this->logger->warning('@failure', [
      '@failure' => $failure->getMessage() . ($cause === NULL ? '' : ' (' . $cause->getMessage() . ')'),
    ]);
  }

}
