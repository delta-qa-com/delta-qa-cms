<?php

declare(strict_types=1);

namespace Drupal\delta_qa;

use Drupal\delta_qa\CmsCore\CmsApiClient;
use Drupal\delta_qa\CmsCore\Endpoint;
use Drupal\delta_qa\CmsCore\Exception\SiteNotFoundException;
use Drupal\delta_qa\CmsCore\Http\HttpTransport;
use Drupal\delta_qa\CmsCore\Model\AutoVerify;
use Drupal\delta_qa\CmsCore\Model\Launch;
use Drupal\delta_qa\CmsCore\Model\Photo;
use Drupal\delta_qa\CmsCore\Model\Site;
use Drupal\delta_qa\CmsCore\Model\Update;
use Drupal\delta_qa\CmsCore\OAuth\OAuthClient;
use Drupal\delta_qa\CmsCore\OAuth\OAuthTokenSource;
use Drupal\delta_qa\CmsCore\OAuth\PendingAuthorization;
use Drupal\delta_qa\CmsCore\SystemClock;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Cache\CacheTagsInvalidatorInterface;
use Drupal\Core\State\StateInterface;
use Drupal\Core\Url;
use Drupal\delta_qa\Exception\NoAuthorizationUnderWayException;
use Drupal\delta_qa\Exception\ReturnAddressRefusedException;
use Drupal\delta_qa\Exception\SiteNotLinkedException;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

/**
 * Links this site to a workspace of Delta-QA in one window, without a key.
 *
 * The method start() registers the site as a client of Delta-QA (once) and
 * gives the address the window opens; the person signs in, or creates an
 * account, and says yes; complete() reads the return of the window, keeps the
 * connection, and creates the site in Delta-QA, which finds the site again
 * when the module is installed again. A site without page, created now or
 * emptied, receives one page of each type the site publishes and is verified
 * at once. A site that has pages keeps them: the module never writes over the
 * pages a person added or removed in Delta-QA.
 *
 * Everything is kept in the state of Drupal, never in its configuration: a
 * link belongs to this copy of the site, not to the copies its configuration
 * is imported on.
 */
final class Linking {

  /**
   * How long the window may stay open before its return is refused.
   */
  public const PENDING_SECONDS = 900;

  public const CLIENT_KEY = 'delta_qa.client';

  public const SITE_KEY = 'delta_qa.site';

  /**
   * Set when Delta-QA no longer holds the linked site, until linked again.
   */
  public const UNLINKED_KEY = 'delta_qa.unlinked';

  /**
   * The connection under way, in the session of the person who started it.
   */
  private const PENDING_SESSION = 'delta_qa.pending';

  /**
   * The latest photo of the home page, kept a moment.
   */
  private const PHOTO_CACHE = 'delta_qa:photo';

  private const PHOTO_SECONDS = 60;

  /**
   * The only image served from this admin: another type could carry a script.
   */
  public const PHOTO_TYPE = 'image/jpeg';

  /**
   * The OAuth client of the connection.
   */
  private readonly OAuthClient $oauth;

  public function __construct(
    private readonly Endpoint $endpoint,
    private readonly HttpTransport $transport,
    private readonly StateConnectionStore $store,
    private readonly StateInterface $state,
    private readonly SecretBox $box,
    private readonly DrupalSite $site,
    private readonly SitePages $pages,
    private readonly RequestStack $requests,
    private readonly TimeInterface $time,
    private readonly CacheBackendInterface $cache,
    private readonly CacheTagsInvalidatorInterface $tags,
  ) {
    $this->oauth = new OAuthClient($endpoint, $transport, new SystemClock());
  }

  /**
   * Where the window comes back: a page of the module in this admin.
   */
  public static function returnAddress(): string {
    return Url::fromRoute('delta_qa.return', [], ['absolute' => TRUE])->toString();
  }

  /**
   * Starts a connection for this person: the address the window opens.
   *
   * @throws \Drupal\delta_qa\Exception\ReturnAddressRefusedException
   *   When the admin cannot receive the return.
   * @throws \Drupal\delta_qa\CmsCore\Exception\DeltaQaException
   */
  public function start(int $userId): string {
    $return = self::returnAddress();
    if (!ReturnAddressPolicy::accepts($return)) {
      throw new ReturnAddressRefusedException('The admin of this site is not served in https: ' . $return);
    }
    $pending = $this->oauth->startAuthorization($this->clientId($return), $return);
    $this->session()->set(self::PENDING_SESSION, [
      'user' => $userId,
      'until' => $this->time->getRequestTime() + self::PENDING_SECONDS,
      'sealed' => $this->box->seal(json_encode($pending->toArray(), JSON_THROW_ON_ERROR)),
    ]);
    return $pending->authorizationUrl;
  }

  /**
   * Reads the return of the window, keeps the connection, creates the site.
   *
   * A site without page receives one page of each type and is verified.
   *
   * @param int $userId
   *   The person the window came back to.
   * @param array<array-key, mixed> $query
   *   The query of the return address.
   *
   * @throws \Drupal\delta_qa\Exception\NoAuthorizationUnderWayException
   *   When this person started no connection, or it expired.
   * @throws \Drupal\delta_qa\CmsCore\Exception\DeltaQaException
   *   When the person refused, or Delta-QA refused the code or the site.
   * @throws \Drupal\delta_qa\Exception\TimezoneNotSetException
   *   When the site has no default time zone.
   */
  public function complete(int $userId, #[\SensitiveParameter] array $query): void {
    $pending = $this->takePending($userId);
    $connection = $this->oauth->completeAuthorization($pending, $query);
    $this->store->save($connection);
    $this->state->set(self::CLIENT_KEY, [
      'clientId' => $pending->clientId,
      'redirectUri' => $pending->redirectUri,
      'api' => $this->endpoint->apiBaseUrl,
    ]);

    $api = $this->api();
    $url = $this->site->url();
    $declarations = $this->site->declarations();
    $pages = $this->pages->proposed();
    $site = $api->createSite($url, $declarations);
    $this->state->set(self::SITE_KEY, ['id' => $site->id, 'url' => $url, 'api' => $this->endpoint->apiBaseUrl]);
    $this->state->delete(self::UNLINKED_KEY);
    $this->tags->invalidateTags([PendingJudgement::CACHE_TAG]);
    // The list is written only to a site without page: the pages a person
    // added, or removed, stay as they are.
    if ($site->created || $api->readPages($site->id) === []) {
      $api->listPages($site->id, $pages);
      $api->verifyNow($site->id);
    }
  }

  /**
   * The site Delta-QA holds for this one.
   *
   * @return array{id: string, url: string}|null
   *   The site, null when it is not linked to the Delta-QA this module talks
   *   to.
   */
  public function linkedSite(): ?array {
    $site = $this->state->get(self::SITE_KEY);
    if (
      !is_array($site) || ($site['api'] ?? NULL) !== $this->endpoint->apiBaseUrl
      || !is_string($site['id'] ?? NULL) || !is_string($site['url'] ?? NULL)
    ) {
      return NULL;
    }
    return ['id' => $site['id'], 'url' => $site['url']];
  }

  /**
   * Whether Delta-QA said it no longer holds the site this one was linked to.
   */
  public function unlinkedByDeltaQa(): bool {
    return is_string($this->state->get(self::UNLINKED_KEY));
  }

  /**
   * Reads the state of the site at Delta-QA.
   *
   * @throws \Drupal\delta_qa\Exception\SiteNotLinkedException
   * @throws \Drupal\delta_qa\Exception\UnreadableSecretException
   *   When the connection was sealed with another hash_salt.
   * @throws \Drupal\delta_qa\CmsCore\Exception\DeltaQaException
   */
  public function readSite(): Site {
    return $this->onTheSite(static fn (CmsApiClient $api, string $id): Site => $api->readSite($id));
  }

  /**
   * Sets the three boxes: which updates launch a verification by themselves.
   *
   * @throws \Drupal\delta_qa\Exception\SiteNotLinkedException
   * @throws \Drupal\delta_qa\Exception\UnreadableSecretException
   *   When the connection was sealed with another hash_salt.
   * @throws \Drupal\delta_qa\CmsCore\Exception\DeltaQaException
   */
  public function setAutoVerify(AutoVerify $boxes): void {
    $this->onTheSite(static fn (CmsApiClient $api, string $id) => $api->setAutoVerify($id, $boxes));
  }

  /**
   * Verify now: Delta-QA verifies this site, whatever its boxes.
   *
   * @throws \Drupal\delta_qa\Exception\SiteNotLinkedException
   * @throws \Drupal\delta_qa\Exception\UnreadableSecretException
   *   When the connection was sealed with another hash_salt.
   * @throws \Drupal\delta_qa\CmsCore\Exception\DeltaQaException
   */
  public function verifyNow(): Launch {
    return $this->onTheSite(static fn (CmsApiClient $api, string $id): Launch => $api->verifyNow($id));
  }

  /**
   * Says an update of this site has just finished.
   *
   * Delta-QA decides, by its boxes, whether to verify the site. Called from
   * the queue of the module, by cron, never while a page loads.
   *
   * @return \Drupal\delta_qa\CmsCore\Model\Launch|null
   *   The verification launched, null when the box of its kind is unticked.
   *
   * @throws \Drupal\delta_qa\Exception\SiteNotLinkedException
   * @throws \Drupal\delta_qa\Exception\UnreadableSecretException
   *   When the connection was sealed with another hash_salt.
   * @throws \Drupal\delta_qa\CmsCore\Exception\DeltaQaException
   *   A SiteVerificationBusyException while a verification visits the pages.
   */
  public function updateFinished(Update $update): ?Launch {
    return $this->onTheSite(static fn (CmsApiClient $api, string $id): ?Launch => $api->updateFinished($id, $update));
  }

  /**
   * The latest photo of the home page, in small, kept a minute.
   *
   * Read by the server of this site: the access to Delta-QA never reaches the
   * browser.
   *
   * @throws \Drupal\delta_qa\Exception\SiteNotLinkedException
   * @throws \UnexpectedValueException
   *   When Delta-QA sends another image than a JPEG.
   * @throws \Drupal\delta_qa\CmsCore\Exception\DeltaQaException
   *   A SitePhotoNotFoundException when no verification took one yet.
   */
  public function homePhoto(): Photo {
    $kept = $this->cache->get(self::PHOTO_CACHE);
    if ($kept !== FALSE && is_string($kept->data)) {
      return new Photo($kept->data, self::PHOTO_TYPE);
    }
    $photo = $this->onTheSite(static fn (CmsApiClient $api, string $id, string $url): Photo => $api->readPhoto($id, $url));
    if ($photo->contentType !== self::PHOTO_TYPE) {
      throw new \UnexpectedValueException('The photo of the home page is no JPEG: ' . $photo->contentType);
    }
    $this->cache->set(self::PHOTO_CACHE, $photo->bytes, $this->time->getRequestTime() + self::PHOTO_SECONDS);
    return $photo;
  }

  /**
   * Calls Delta-QA on the linked site.
   *
   * A site Delta-QA no longer holds, deleted there, is forgotten: the page of
   * the module offers to connect again, the connection kept, and no call
   * leaves for it any more.
   *
   * @param \Closure(\Drupal\delta_qa\CmsCore\CmsApiClient, string, string): T $call
   *   The call, given the client, the identifier and the address of the site.
   *
   * @return T
   *   What the call answers.
   *
   * @throws \Drupal\delta_qa\Exception\SiteNotLinkedException
   * @throws \Drupal\delta_qa\Exception\UnreadableSecretException
   *   When the connection was sealed with another hash_salt.
   * @throws \Drupal\delta_qa\CmsCore\Exception\DeltaQaException
   *
   * @template T
   */
  private function onTheSite(\Closure $call): mixed {
    $site = $this->linkedSite();
    if ($site === NULL) {
      throw new SiteNotLinkedException('The site is not linked to Delta-QA');
    }
    try {
      return $call($this->api(), $site['id'], $site['url']);
    }
    catch (SiteNotFoundException $deleted) {
      $this->state->delete(self::SITE_KEY);
      $this->state->delete(PendingJudgement::KEY);
      $this->state->set(self::UNLINKED_KEY, $site['id']);
      $this->cache->delete(self::PHOTO_CACHE);
      $this->tags->invalidateTags([PendingJudgement::CACHE_TAG]);
      throw $deleted;
    }
  }

  /**
   * The client of the CMS API, on the stored connection.
   */
  private function api(): CmsApiClient {
    return new CmsApiClient(
      $this->endpoint,
      new OAuthTokenSource($this->store, $this->oauth, new SystemClock()),
      $this->transport,
    );
  }

  /**
   * The client this site registered at Delta-QA for this return address.
   *
   * The one a connection already used, or a new one: an address that never
   * connected is registered at each window, Delta-QA forgets it after a few
   * days.
   */
  private function clientId(string $returnAddress): string {
    $client = $this->state->get(self::CLIENT_KEY);
    if (
      is_array($client) && ($client['redirectUri'] ?? NULL) === $returnAddress
      && ($client['api'] ?? NULL) === $this->endpoint->apiBaseUrl && is_string($client['clientId'] ?? NULL)
    ) {
      return $client['clientId'];
    }
    return $this->oauth->register($this->site->declarations()->name, $returnAddress);
  }

  /**
   * Takes the connection this person started, once.
   */
  private function takePending(int $userId): PendingAuthorization {
    $session = $this->session();
    $kept = $session->get(self::PENDING_SESSION);
    $session->remove(self::PENDING_SESSION);
    if (
      !is_array($kept) || ($kept['user'] ?? NULL) !== $userId || !is_string($kept['sealed'] ?? NULL)
      || !is_int($kept['until'] ?? NULL) || $kept['until'] < $this->time->getRequestTime()
    ) {
      throw new NoAuthorizationUnderWayException('No connection under way for user ' . $userId);
    }
    $stored = json_decode($this->box->open($kept['sealed']), TRUE, 4, JSON_THROW_ON_ERROR);
    if (!is_array($stored)) {
      throw new NoAuthorizationUnderWayException('The connection under way for user ' . $userId . ' is unreadable');
    }
    return PendingAuthorization::fromArray($stored);
  }

  /**
   * The session of the person in the admin.
   */
  private function session(): SessionInterface {
    $request = $this->requests->getCurrentRequest();
    if ($request === NULL || !$request->hasSession()) {
      throw new \LogicException('A connection is started and completed from a page of the admin');
    }
    return $request->getSession();
  }

}
