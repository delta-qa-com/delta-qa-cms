<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\OAuth;

/**
 * An authorization the site started.
 *
 * The browser of the person goes to its authorizationUrl. The CMS keeps it
 * until the browser comes back to the return address: a few minutes, and for
 * the person who started it only. Its PKCE verifier never shows in a dump.
 */
final class PendingAuthorization {

  private const HIDDEN = '[hidden]';

  public function __construct(
    public readonly string $clientId,
    public readonly string $redirectUri,
    public readonly string $state,
    #[\SensitiveParameter] public readonly string $codeVerifier,
    public readonly string $authorizationUrl,
  ) {
  }

  /**
   * Returns what the CMS stores until the browser comes back.
   *
   * @return array{clientId: string, redirectUri: string, state: string, codeVerifier: string, authorizationUrl: string}
   *   The authorization, for fromArray() to read back.
   */
  public function toArray(): array {
    return [
      'clientId' => $this->clientId,
      'redirectUri' => $this->redirectUri,
      'state' => $this->state,
      'codeVerifier' => $this->codeVerifier,
      'authorizationUrl' => $this->authorizationUrl,
    ];
  }

  /**
   * Reads back what the CMS stored.
   *
   * @param array<array-key, mixed> $stored
   *   What toArray() gave.
   *
   * @return self
   *   The authorization.
   *
   * @throws \InvalidArgumentException
   *   When a value is missing.
   */
  public static function fromArray(#[\SensitiveParameter] array $stored): self {
    return new self(
      Stored::string($stored, 'clientId'),
      Stored::string($stored, 'redirectUri'),
      Stored::string($stored, 'state'),
      Stored::string($stored, 'codeVerifier'),
      Stored::string($stored, 'authorizationUrl'),
    );
  }

  /**
   * Returns what a dump shows.
   *
   * @return array<string, string>
   *   The authorization, its verifier hidden.
   */
  public function __debugInfo(): array {
    return ['codeVerifier' => self::HIDDEN] + $this->toArray();
  }

}
