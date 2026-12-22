<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Http;

/**
 * Sends one HTTP request.
 *
 * Each CMS brings its own: WordPress uses wp_remote_request(), Drupal its
 * Guzzle client. The core never picks a client.
 *
 * An implementation sends the headers of the request as they are,
 * Content-Length included, and never sends a body in chunks. It follows no
 * redirect, and answers every status it receives, 4xx and 5xx included.
 */
interface HttpTransportInterface {

  /**
   * The seconds an implementation waits for an answer.
   *
   * The core calls when a person of the admin asks for something, or from a
   * deferred task.
   */
  public const TIMEOUT_SECONDS = 20;

  /**
   * Sends a request, and waits for its answer.
   *
   * @throws \DeltaQa\Cms\Core\Exception\TransportException
   *   When no answer arrives: name resolution, connection, TLS, timeout.
   */
  public function send(HttpRequest $request): HttpResponse;

}
