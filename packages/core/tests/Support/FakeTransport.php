<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Tests\Support;

use DeltaQa\Cms\Core\Http\HttpRequest;
use DeltaQa\Cms\Core\Http\HttpResponse;
use DeltaQa\Cms\Core\Http\HttpTransportInterface;

/**
 * Answers the responses it was given, in order, and keeps the requests it received.
 */
final class FakeTransport implements HttpTransportInterface {

  /** @var list<HttpRequest> */
  public array $requests = [];

  /** @var (\Closure(HttpRequest): void)|null what another process does while this one waits for an answer */
  public ?\Closure $meanwhile = NULL;

  /** @var list<HttpResponse|\Throwable> */
  private array $answers = [];

  /**
   * @param array<string, string>|list<mixed>|null $json
   * @param array<string, string>                  $headers
   */
  public function answer(int $status, array|string|null $json = NULL, array $headers = []): self {
    $body = is_array($json) ? json_encode($json, JSON_THROW_ON_ERROR) : ($json ?? '');
    $this->answers[] = new HttpResponse($status, $headers + ['Content-Type' => 'application/json'], $body);

    return $this;
  }

  public function fail(\Throwable $failure): self {
    $this->answers[] = $failure;

    return $this;
  }

  public function send(HttpRequest $request): HttpResponse {
    $this->requests[] = $request;
    if ($this->meanwhile !== NULL) {
      ($this->meanwhile)($request);
    }
    $answer = array_shift($this->answers);
    if ($answer === NULL) {
      throw new \LogicException('The test gave no answer for ' . $request->method . ' ' . $request->url);
    }
    if ($answer instanceof \Throwable) {
      throw $answer;
    }

    return $answer;
  }

  public function last(): HttpRequest {
    $last = end($this->requests);
    if ($last === FALSE) {
      throw new \LogicException('No request was sent');
    }

    return $last;
  }

  /**
   * @return array<array-key, mixed>
   */
  public function lastJson(): array {
    $decoded = json_decode($this->last()->body ?? '', TRUE, 32, JSON_THROW_ON_ERROR);
    if (!is_array($decoded)) {
      throw new \LogicException('The last body is not a JSON object or array');
    }

    return $decoded;
  }

  /**
   * @return array<array-key, mixed>
   */
  public function lastForm(): array {
    parse_str($this->last()->body ?? '', $form);

    return $form;
  }

}
