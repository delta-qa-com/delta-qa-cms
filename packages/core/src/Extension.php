<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core;

use DeltaQa\Cms\Core\Http\HttpTransportInterface;
use DeltaQa\Cms\Core\Link\Linking;
use DeltaQa\Cms\Core\Link\MemoryInterface;
use DeltaQa\Cms\Core\Link\SiteDescriptionInterface;
use DeltaQa\Cms\Core\Link\SiteLink;
use DeltaQa\Cms\Core\OAuth\ConnectionStoreInterface;
use DeltaQa\Cms\Core\OAuth\OAuthClient;
use DeltaQa\Cms\Core\Updates\SoftwareInventoryInterface;
use DeltaQa\Cms\Core\Updates\ToldVersions;
use DeltaQa\Cms\Core\Updates\UpdateReporter;

/**
 * What the extension of a CMS does, put together from what its CMS gives.
 *
 * It holds the window that links the site, the link once it is made, and the
 * updates told. The CMS draws the screens, and calls it at the right time.
 */
final class Extension {

  /**
   * The window that links the site.
   */
  public readonly Linking $linking;

  /**
   * The link of the site, once it is made.
   */
  public readonly SiteLink $link;

  /**
   * The updates of the site, told to Delta-QA.
   */
  public readonly UpdateReporter $updates;

  /**
   * Constructs a new Extension object.
   *
   * @param \DeltaQa\Cms\Core\Endpoint $endpoint
   *   The Delta-QA the extension talks to.
   * @param \DeltaQa\Cms\Core\Http\HttpTransportInterface $transport
   *   What sends an HTTP request.
   * @param \DeltaQa\Cms\Core\OAuth\ConnectionStoreInterface $connections
   *   Where the access of the site is kept, sealed.
   * @param \DeltaQa\Cms\Core\Link\MemoryInterface $memory
   *   What to remember from one request to the next, never a secret.
   * @param \DeltaQa\Cms\Core\Link\SiteDescriptionInterface $description
   *   What the CMS says of its site.
   * @param \DeltaQa\Cms\Core\Updates\SoftwareInventoryInterface $inventory
   *   The software of the site, with its versions.
   * @param \DeltaQa\Cms\Core\ClockInterface $clock
   *   The present.
   * @param \Closure(\DeltaQa\Cms\Core\Exception\DeltaQaException): void $log
   *   Writes in the log of the CMS a failure no one is there to read.
   */
  public function __construct(
    Endpoint $endpoint,
    HttpTransportInterface $transport,
    ConnectionStoreInterface $connections,
    MemoryInterface $memory,
    SiteDescriptionInterface $description,
    SoftwareInventoryInterface $inventory,
    ClockInterface $clock,
    \Closure $log,
  ) {
    $oauth = new OAuthClient($endpoint, $transport, $clock);
    $told = new ToldVersions($memory);
    $this->link = new SiteLink($endpoint, $transport, $oauth, $connections, $memory, $description, $clock, $log);
    $this->linking = new Linking($this->link, $endpoint, $transport, $oauth, $description, $inventory, $told, $clock);
    $this->updates = new UpdateReporter($this->link, $inventory, $told, $memory, $clock, $log);
  }

}
