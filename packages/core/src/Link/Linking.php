<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Link;

use DeltaQa\Cms\Core\ClockInterface;
use DeltaQa\Cms\Core\CmsApiClient;
use DeltaQa\Cms\Core\Endpoint;
use DeltaQa\Cms\Core\Exception\DeltaQaException;
use DeltaQa\Cms\Core\Http\HttpTransportInterface;
use DeltaQa\Cms\Core\Model\PageRequest;
use DeltaQa\Cms\Core\OAuth\HeldConnection;
use DeltaQa\Cms\Core\OAuth\OAuthClient;
use DeltaQa\Cms\Core\OAuth\OAuthTokenSource;
use DeltaQa\Cms\Core\OAuth\PendingAuthorization;
use DeltaQa\Cms\Core\Updates\SoftwareInventoryInterface;
use DeltaQa\Cms\Core\Updates\ToldVersions;

/**
 * Links the site to a workspace of Delta-QA in one window.
 *
 * There is no key to copy. The method authorize() gives the address the window
 * opens. The person signs in, or creates an account, and agrees. The method
 * connect() then reads the return of the window.
 *
 * The site is linked only once Delta-QA holds it and its pages. A window that
 * ends on a failure leaves the link of before as it was, and its own connection
 * is withdrawn.
 */
final class Linking {

  public function __construct(
    private readonly SiteLink $link,
    private readonly Endpoint $endpoint,
    private readonly HttpTransportInterface $transport,
    private readonly OAuthClient $oauth,
    private readonly SiteDescriptionInterface $description,
    private readonly SoftwareInventoryInterface $inventory,
    private readonly ToldVersions $told,
    private readonly ClockInterface $clock,
  ) {
  }

  /**
   * Starts a connection.
   *
   * The CMS keeps what is answered for the person who started it, a few
   * minutes, and opens its authorizationUrl.
   *
   * @param string $returnAddress
   *   The page of the extension in the admin, where the window comes back.
   *
   * @return \DeltaQa\Cms\Core\OAuth\PendingAuthorization
   *   The authorization under way.
   *
   * @throws \DeltaQa\Cms\Core\Exception\DeltaQaException
   *   When Delta-QA cannot be reached.
   */
  public function authorize(string $returnAddress): PendingAuthorization {
    $client = $this->oauth->register($this->description->declarations()->name, $returnAddress);

    return $this->oauth->startAuthorization($client, $returnAddress);
  }

  /**
   * Reads the return of the window, and links the site.
   *
   * A site without any page, created now or emptied, receives the pages the CMS
   * proposes, as many as a site lists, and is checked at once. A site that has
   * some keeps them, as a person set them at Delta-QA.
   *
   * @param \DeltaQa\Cms\Core\OAuth\PendingAuthorization $pending
   *   The authorization the CMS kept for this person.
   * @param array<array-key, mixed> $query
   *   The query of the return address.
   *
   * @return \DeltaQa\Cms\Core\Exception\DeltaQaException|null
   *   Why the first check could not start, the site being linked all the same.
   *   NULL when nothing prevented it.
   *
   * @throws \DeltaQa\Cms\Core\Exception\DeltaQaException
   *   When the person refused, or when Delta-QA refused the code or the site:
   *   it is not linked.
   */
  public function connect(PendingAuthorization $pending, #[\SensitiveParameter] array $query): ?DeltaQaException {
    $given = $this->oauth->completeAuthorization($pending, $query);
    $held = new HeldConnection($given);
    try {
      $url = $this->description->url();
      $declarations = $this->description->declarations();
      $api = new CmsApiClient($this->endpoint, new OAuthTokenSource($held, $this->oauth, $this->clock), $this->transport);
      $site = $api->createSite($url, $declarations);
      $withoutPage = $site->created || $api->readPages($site->id) === [];
      if ($withoutPage) {
        $api->listPages($site->id, array_slice($this->description->pages(), 0, PageRequest::MAX_LISTED));
      }
    }
    catch (\Throwable $failure) {
      $this->link->withdraw($held->load());

      throw $failure;
    }
    $this->link->establish($held->load(), $site->id, $url, $declarations);

    return $this->firstCheck($withoutPage);
  }

  /**
   * Checks a site that has just been linked, when it had no page.
   *
   * The versions are noted as told when a check follows, since it covers them,
   * or when none ever was. Otherwise, what moved while the site was not linked
   * is said next.
   */
  private function firstCheck(bool $withoutPage): ?DeltaQaException {
    $refused = NULL;
    $launched = FALSE;
    try {
      if ($withoutPage || $this->link->statusOf($this->link->readSite()) === CheckStatus::NeverChecked) {
        $this->link->verifyNow();
        $launched = TRUE;
      }
    }
    catch (DeltaQaException $failure) {
      $refused = $failure;
    }
    if ($launched || $this->told->none()) {
      $this->told->cover($this->inventory->installed());
    }

    return $refused;
  }

}
