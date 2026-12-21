<?php

declare(strict_types=1);

namespace Drupal\delta_qa\Http;

use Drupal\delta_qa\CmsCore\Exception\TransportException;
use Drupal\delta_qa\CmsCore\Http\HttpRequest;
use Drupal\delta_qa\CmsCore\Http\HttpResponse;
use Drupal\delta_qa\CmsCore\Http\HttpTransport;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\RequestOptions;

/**
 * Sends the requests of the core through the HTTP client of Drupal.
 *
 * The headers leave as they are, no redirect is followed, every status is
 * answered. Only a request that got no answer at all raises.
 */
final class GuzzleTransport implements HttpTransport {

  /**
   * Seconds a call may last: a gesture of the admin, or a task of cron.
   */
  private const TIMEOUT_SECONDS = 20;

  public function __construct(private readonly ClientInterface $client) {
  }

  /**
   * {@inheritdoc}
   */
  public function send(HttpRequest $request): HttpResponse {
    $options = [
      RequestOptions::HEADERS => $request->headers,
      RequestOptions::HTTP_ERRORS => FALSE,
      RequestOptions::ALLOW_REDIRECTS => FALSE,
      RequestOptions::TIMEOUT => self::TIMEOUT_SECONDS,
    ];
    if ($request->body !== NULL) {
      $options[RequestOptions::BODY] = $request->body;
    }
    try {
      $response = $this->client->request($request->method, $request->url, $options);
    }
    catch (GuzzleException $failure) {
      // The message of Guzzle names the failure and the address, never a
      // header: no token in it.
      throw new TransportException(sprintf('No answer from %s %s: %s', $request->method, $request->url, $failure->getMessage()), 0, $failure);
    }
    $headers = [];
    foreach ($response->getHeaders() as $name => $values) {
      $headers[(string) $name] = implode(', ', $values);
    }
    return new HttpResponse($response->getStatusCode(), $headers, (string) $response->getBody());
  }

}
