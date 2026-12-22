<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core;

use DeltaQa\Cms\Core\Exception\ApiException;
use DeltaQa\Cms\Core\Exception\InvalidTokenException;
use DeltaQa\Cms\Core\Exception\TokenExpiredException;
use DeltaQa\Cms\Core\Exception\UnexpectedResponseException;
use DeltaQa\Cms\Core\Http\HttpRequest;
use DeltaQa\Cms\Core\Http\HttpResponse;
use DeltaQa\Cms\Core\Http\HttpTransportInterface;
use DeltaQa\Cms\Core\Json\JsonBody;
use DeltaQa\Cms\Core\Json\JsonObject;
use DeltaQa\Cms\Core\Model\AutoVerify;
use DeltaQa\Cms\Core\Model\CreatedSite;
use DeltaQa\Cms\Core\Model\Launch;
use DeltaQa\Cms\Core\Model\Page;
use DeltaQa\Cms\Core\Model\PageRequest;
use DeltaQa\Cms\Core\Model\Photo;
use DeltaQa\Cms\Core\Model\Site;
use DeltaQa\Cms\Core\Model\SiteDeclarations;
use DeltaQa\Cms\Core\Model\Update;
use DeltaQa\Cms\Core\Token\TokenSourceInterface;

/**
 * The CMS API of Delta-QA: one method per operation of its contract.
 *
 * Every method raises a DeltaQaException when it cannot do what it says: a
 * subclass of ApiException per error code Delta-QA answers, an
 * UnexpectedResponseException for an answer the contract does not describe, a
 * TransportException when no answer arrives. It never answers a default value
 * in place of a failure. When Delta-QA refuses a token before its time, the
 * token is renewed and the call sent again, once.
 *
 * Call it from a deferred task of the CMS, never while a page of the admin
 * loads.
 */
final class CmsApiClient {

  public function __construct(
    private readonly Endpoint $endpoint,
    private readonly TokenSourceInterface $tokens,
    private readonly HttpTransportInterface $transport,
  ) {
  }

  /**
   * Links the site at this address to the workspace of the token.
   *
   * When the workspace already holds a site at this address, that site is
   * answered: its declarations are recorded, its boxes and pages kept.
   *
   * @param string $url
   *   The absolute http or https address of the site, as the CMS names it.
   * @param \DeltaQa\Cms\Core\Model\SiteDeclarations $declarations
   *   What the CMS says of the site.
   *
   * @return \DeltaQa\Cms\Core\Model\CreatedSite
   *   The site, created or found again.
   *
   * @throws \DeltaQa\Cms\Core\Exception\DeltaQaException
   *   When Delta-QA refuses the site, or cannot be reached.
   */
  public function createSite(string $url, SiteDeclarations $declarations): CreatedSite {
    $response = $this->call('POST', '/sites', ['url' => $url] + $declarations->toJson(), [200, 201]);

    return new CreatedSite(JsonObject::fromBody($response)->string('id'), $response->status === 201);
  }

  /**
   * Reads the state of a site.
   *
   * @throws \DeltaQa\Cms\Core\Exception\DeltaQaException
   *   When the site cannot be read.
   */
  public function readSite(string $siteId): Site {
    return Site::fromJson(JsonObject::fromBody($this->call('GET', self::site($siteId), NULL, [200])));
  }

  /**
   * Records what the CMS says of the site now.
   *
   * It is called after an update of the CMS, or a change of name, of language
   * or of time zone.
   *
   * @throws \DeltaQa\Cms\Core\Exception\DeltaQaException
   *   When it could not be recorded.
   */
  public function declareSite(string $siteId, SiteDeclarations $declarations): void {
    $this->call('PUT', self::site($siteId), $declarations->toJson(), [204]);
  }

  /**
   * Reads the pages Delta-QA visits.
   *
   * @param string $siteId
   *   The site at Delta-QA.
   *
   * @return list<\DeltaQa\Cms\Core\Model\Page>
   *   The pages, in the order of the list of the site.
   *
   * @throws \DeltaQa\Cms\Core\Exception\DeltaQaException
   *   When the pages cannot be read.
   */
  public function readPages(string $siteId): array {
    return array_map(
      static fn (JsonObject $page): Page => Page::fromJson($page),
      JsonObject::listFromBody($this->call('GET', self::site($siteId) . '/pages', NULL, [200])),
    );
  }

  /**
   * Replaces the list of the pages of the site.
   *
   * The pages absent from the new list leave, the new ones enter at the end.
   *
   * @param string $siteId
   *   The site at Delta-QA.
   * @param list<\DeltaQa\Cms\Core\Model\PageRequest> $pages
   *   The whole new list.
   *
   * @throws \DeltaQa\Cms\Core\Exception\DeltaQaException
   *   When the list could not be replaced.
   */
  public function listPages(string $siteId, array $pages): void {
    $this->call(
      'PUT',
      self::site($siteId) . '/pages',
      array_map(static fn (PageRequest $page): array => $page->toJson(), $pages),
      [204],
    );
  }

  /**
   * Reads the latest screenshot of a page, in small.
   *
   * @param string $siteId
   *   The site at Delta-QA.
   * @param string $url
   *   The address of the page, as the list of the pages names it.
   *
   * @return \DeltaQa\Cms\Core\Model\Photo
   *   The image the admin of the CMS shows.
   *
   * @throws \DeltaQa\Cms\Core\Exception\SitePhotoNotFoundException
   *   When no check has visited the page yet.
   * @throws \DeltaQa\Cms\Core\Exception\DeltaQaException
   *   When the image cannot be read.
   */
  public function readPhoto(string $siteId, string $url): Photo {
    $response = $this->call('GET', self::site($siteId) . '/photo?url=' . rawurlencode($url), NULL, [200], 'image/jpeg, application/json');
    $type = strtolower(trim(explode(';', $response->header('Content-Type') ?? '')[0]));
    // The admin serves what it receives here: another type of image could carry
    // a script.
    if ($type !== Photo::TYPE) {
      throw new UnexpectedResponseException('The photo of a page is no JPEG: ' . ($type === '' ? 'no Content-Type' : $type), $response->status);
    }

    return new Photo($response->body);
  }

  /**
   * Reads which updates launch a check by themselves.
   *
   * @throws \DeltaQa\Cms\Core\Exception\DeltaQaException
   *   When the boxes of the site cannot be read.
   */
  public function readAutoVerify(string $siteId): AutoVerify {
    return AutoVerify::fromJson(JsonObject::fromBody($this->call('GET', self::site($siteId) . '/auto-verify', NULL, [200])));
  }

  /**
   * Sets which updates launch a check by themselves.
   *
   * @throws \DeltaQa\Cms\Core\Exception\DeltaQaException
   *   When the boxes of the site could not be set.
   */
  public function setAutoVerify(string $siteId, AutoVerify $boxes): void {
    $this->call('PUT', self::site($siteId) . '/auto-verify', $boxes->toJson(), [204]);
  }

  /**
   * Says that an update of the site has just finished.
   *
   * Delta-QA decides whether to check the site, by the box of the kind of
   * update.
   *
   * @param string $siteId
   *   The site at Delta-QA.
   * @param \DeltaQa\Cms\Core\Model\Update $update
   *   The update, and what it moved.
   *
   * @return \DeltaQa\Cms\Core\Model\Launch|null
   *   The check launched. NULL when the box is unticked: nothing happens.
   *
   * @throws \DeltaQa\Cms\Core\Exception\SiteVerificationBusyException
   *   When a check is visiting the pages: the update is to be said again once
   *   it is over.
   * @throws \DeltaQa\Cms\Core\Exception\DeltaQaException
   *   When Delta-QA refuses the update, or cannot be reached.
   */
  public function updateFinished(string $siteId, Update $update): ?Launch {
    $response = $this->call('POST', self::site($siteId) . '/updates', $update->toJson(), [202, 204]);

    return $response->status === 204 ? NULL : Launch::fromJson(JsonObject::fromBody($response));
  }

  /**
   * Checks the site now, whatever its boxes.
   *
   * @throws \DeltaQa\Cms\Core\Exception\DeltaQaException
   *   When no check could be launched.
   */
  public function verifyNow(string $siteId): Launch {
    return Launch::fromJson(JsonObject::fromBody($this->call('POST', self::site($siteId) . '/verifications', NULL, [202])));
  }

  /**
   * Returns the path of a site in the API.
   */
  private static function site(string $siteId): string {
    if ($siteId === '') {
      throw new \InvalidArgumentException('A site identifier is not empty');
    }

    return '/sites/' . rawurlencode($siteId);
  }

  /**
   * Makes a call, once more when Delta-QA refuses the token it was made with.
   *
   * @param non-empty-string $method
   *   The HTTP method.
   * @param string $path
   *   The path of the operation, after the address of the API.
   * @param array<array-key, mixed>|null $body
   *   What is sent as JSON. NULL to send nothing.
   * @param list<int> $expected
   *   The statuses the contract answers on success.
   * @param string $accept
   *   What the operation answers on success. A refusal is always JSON.
   *
   * @return \DeltaQa\Cms\Core\Http\HttpResponse
   *   The answer, one of the expected ones.
   */
  private function call(string $method, string $path, ?array $body, array $expected, string $accept = 'application/json'): HttpResponse {
    $token = $this->tokens->accessToken();
    try {
      return $this->send($token, $method, $path, $body, $expected, $accept);
    }
    catch (TokenExpiredException | InvalidTokenException $refused) {
      if (!$this->tokens->renew($token)) {
        throw $refused;
      }
    }

    return $this->send($this->tokens->accessToken(), $method, $path, $body, $expected, $accept);
  }

  /**
   * Makes a call with a token.
   *
   * @param string $token
   *   The bearer token of the call.
   * @param non-empty-string $method
   *   The HTTP method.
   * @param string $path
   *   The path of the operation, after the address of the API.
   * @param array<array-key, mixed>|null $body
   *   What is sent as JSON. NULL to send nothing.
   * @param list<int> $expected
   *   The statuses the contract answers on success.
   * @param string $accept
   *   What the operation answers on success. A refusal is always JSON.
   *
   * @return \DeltaQa\Cms\Core\Http\HttpResponse
   *   The answer, one of the expected ones.
   */
  private function send(#[\SensitiveParameter] string $token, string $method, string $path, ?array $body, array $expected, string $accept): HttpResponse {
    $headers = ['Accept' => $accept, 'Authorization' => 'Bearer ' . $token];
    $encoded = NULL;
    if ($body !== NULL) {
      $headers['Content-Type'] = 'application/json';
      $encoded = JsonBody::of($body);
    }
    $response = $this->transport->send(new HttpRequest($method, $this->endpoint->apiBaseUrl . $path, $headers, $encoded));
    if (in_array($response->status, $expected, TRUE)) {
      return $response;
    }
    if ($response->status >= 400) {
      throw self::refusal($response);
    }

    throw new UnexpectedResponseException(
      sprintf('%s %s answered %d, which the contract does not list', $method, $path, $response->status),
      $response->status,
    );
  }

  /**
   * Reads the error Delta-QA answered.
   */
  private static function refusal(HttpResponse $response): ApiException {
    $error = JsonObject::fromBody($response);
    $retryAfter = $response->header('Retry-After');

    return ApiException::of(
      $response->status,
      $error->string('code'),
      $error->string('message'),
      $error->object('params')->toArray(),
      $error->string('ticket'),
      $retryAfter !== NULL && ctype_digit($retryAfter) ? (int) $retryAfter : NULL,
    );
  }

}
