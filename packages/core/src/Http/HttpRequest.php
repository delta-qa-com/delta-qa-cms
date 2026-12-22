<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Http;

/**
 * An HTTP request the core asks a transport to send.
 *
 * Neither its Authorization header nor its body, which may hold a token, shows
 * in a dump.
 */
final class HttpRequest {

  /**
   * What a dump shows in place of a secret.
   */
  private const HIDDEN = '[hidden]';

  /**
   * The headers of the request, by their name.
   *
   * @var array<string, string>
   */
  public readonly array $headers;

  /**
   * Constructs a new HttpRequest object.
   *
   * @param non-empty-string $method
   *   The HTTP method.
   * @param string $url
   *   The address of the request.
   * @param array<string, string> $headers
   *   The headers, by their name. Content-Length is set here for a request with
   *   a body.
   * @param string|null $body
   *   What the request sends. NULL to send nothing.
   */
  public function __construct(
    public readonly string $method,
    public readonly string $url,
    #[\SensitiveParameter] array $headers,
    #[\SensitiveParameter] public readonly ?string $body = NULL,
  ) {
    if ($body !== NULL || in_array($method, ['POST', 'PUT', 'PATCH'], TRUE)) {
      $headers['Content-Length'] = (string) strlen($body ?? '');
    }
    $this->headers = $headers;
  }

  /**
   * Returns what a dump shows.
   *
   * @return array<string, mixed>
   *   The request, without its secrets.
   */
  public function __debugInfo(): array {
    return [
      'method' => $this->method,
      'url' => $this->url,
      'headers' => self::withoutSecrets($this->headers),
      'body' => $this->body === NULL ? NULL : self::HIDDEN,
    ];
  }

  /**
   * Hides the secrets of the headers of a request.
   *
   * @param array<string, string> $headers
   *   The headers, by their name.
   *
   * @return array<string, string>
   *   The headers, the value of Authorization hidden.
   */
  public static function withoutSecrets(array $headers): array {
    foreach ($headers as $name => $value) {
      if (strcasecmp($name, 'Authorization') === 0) {
        $headers[$name] = self::HIDDEN;
      }
    }

    return $headers;
  }

}
