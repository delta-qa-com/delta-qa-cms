<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Tests\Support;

use DeltaQa\Cms\Core\Exception\TransportException;
use DeltaQa\Cms\Core\Http\HttpRequest;
use DeltaQa\Cms\Core\Http\HttpResponse;
use DeltaQa\Cms\Core\Http\HttpTransportInterface;

/**
 * Carries the calls of the core to the Delta-QA in memory.
 */
final class DeltaQaTransport implements HttpTransportInterface {

  public function __construct(private readonly DeltaQaInMemory $deltaQa) {
  }

  /**
   * {@inheritdoc}
   */
  public function send(HttpRequest $request): HttpResponse {
    $answer = $this->deltaQa->answer($request->method, $request->url, $request->headers, $request->body)
      ?? throw new TransportException('Delta-QA is out of reach');

    return new HttpResponse($answer['status'], $answer['headers'], $answer['body']);
  }

}
