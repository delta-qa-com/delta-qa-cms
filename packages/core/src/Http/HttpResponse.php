<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Http;

/**
 * The answer a transport received, whatever its status.
 *
 * Its body, which may hold a token, never shows in a dump.
 */
final class HttpResponse {

  /**
   * The headers of the answer, by their name in lower case.
   *
   * @var array<string, string>
   */
  private readonly array $headers;

  /**
   * Constructs a new HttpResponse object.
   *
   * @param int $status
   *   The HTTP status.
   * @param array<string, string> $headers
   *   The headers by their name, in any case.
   * @param string $body
   *   What was answered.
   */
  public function __construct(
    public readonly int $status,
    array $headers,
    #[\SensitiveParameter] public readonly string $body,
  ) {
    $this->headers = array_change_key_case($headers, CASE_LOWER);
  }

  /**
   * Returns the value of a header.
   *
   * @param string $name
   *   The name of the header, in any case.
   *
   * @return string|null
   *   Its value. NULL when the answer has no such header.
   */
  public function header(string $name): ?string {
    return $this->headers[strtolower($name)] ?? NULL;
  }

  /**
   * Returns what a dump shows.
   *
   * @return array<string, mixed>
   *   The answer, without its body.
   */
  public function __debugInfo(): array {
    return ['status' => $this->status, 'headers' => $this->headers, 'body' => '[hidden]'];
  }

}
