<?php

declare(strict_types=1);

namespace Drupal\Tests\delta_qa\Support;

use Drupal\delta_qa\CmsCore\Http\HttpRequest;
use Drupal\delta_qa\CmsCore\Http\HttpResponse;
use Drupal\delta_qa\CmsCore\Http\HttpTransport;

/**
 * Delta-QA simulated: answers what it was given, in order, keeps the requests.
 */
final class FakeTransport implements HttpTransport {

  /**
   * The requests received.
   *
   * @var list<\Drupal\delta_qa\CmsCore\Http\HttpRequest>
   */
  public array $requests = [];

  /**
   * The answers to give.
   *
   * @var list<\Drupal\delta_qa\CmsCore\Http\HttpResponse|\Throwable>
   */
  private array $answers = [];

  /**
   * Gives the next answer.
   *
   * @param int $status
   *   Its status.
   * @param array<array-key, mixed>|string|null $json
   *   Its body: JSON when an array.
   * @param array<string, string> $headers
   *   Its headers.
   */
  public function answer(int $status, array|string|null $json = NULL, array $headers = []): self {
    $body = is_array($json) ? json_encode($json, JSON_THROW_ON_ERROR) : ($json ?? '');
    $this->answers[] = new HttpResponse($status, $headers + ['Content-Type' => 'application/json'], $body);
    return $this;
  }

  /**
   * Gives no answer at all to the next request.
   */
  public function fail(\Throwable $failure): self {
    $this->answers[] = $failure;
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function send(HttpRequest $request): HttpResponse {
    $this->requests[] = $request;
    $answer = array_shift($this->answers);
    if ($answer === NULL) {
      throw new \LogicException('The test gave no answer for ' . $request->method . ' ' . $request->url);
    }
    if ($answer instanceof \Throwable) {
      throw $answer;
    }
    return $answer;
  }

  /**
   * The requests received, as « METHOD path » after the address of Delta-QA.
   *
   * @return list<string>
   *   Each request.
   */
  public function calls(): array {
    return array_map(
      static fn (HttpRequest $request): string => $request->method . ' ' . preg_replace('#^https?://[^/]+#', '', $request->url),
      $this->requests,
    );
  }

  /**
   * The JSON body of the request received to this method and path.
   *
   * @return array<array-key, mixed>
   *   The body.
   */
  public function bodyOf(string $call): array {
    foreach ($this->requests as $request) {
      if ($request->method . ' ' . preg_replace('#^https?://[^/]+#', '', $request->url) === $call) {
        $body = json_decode($request->body ?? '', TRUE, 32, JSON_THROW_ON_ERROR);
        if (!is_array($body)) {
          throw new \LogicException('The body of ' . $call . ' is no JSON object or array');
        }
        return $body;
      }
    }
    throw new \LogicException('No request ' . $call . ' among ' . implode(', ', $this->calls()));
  }

}
