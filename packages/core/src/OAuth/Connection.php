<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\OAuth;

/**
 * The connection a person gave the site on a workspace.
 *
 * It is the client the site registered, and its tokens, which never show in a
 * dump.
 */
final class Connection {

  private const HIDDEN = '[hidden]';

  public function __construct(
    public readonly string $clientId,
    #[\SensitiveParameter] public readonly string $accessToken,
    #[\SensitiveParameter] public readonly string $refreshToken,
    public readonly \DateTimeImmutable $expiresAt,
  ) {
  }

  /**
   * Whether the access token is expired at this moment.
   */
  public function expiresBefore(\DateTimeImmutable $moment): bool {
    return $this->expiresAt <= $moment;
  }

  /**
   * Returns what the CMS stores of the connection.
   *
   * @return array{clientId: string, accessToken: string, refreshToken: string, expiresAt: int}
   *   The connection, for fromArray() to read back.
   */
  public function toArray(): array {
    return [
      'clientId' => $this->clientId,
      'accessToken' => $this->accessToken,
      'refreshToken' => $this->refreshToken,
      'expiresAt' => $this->expiresAt->getTimestamp(),
    ];
  }

  /**
   * Reads back what the CMS stored.
   *
   * @param array<array-key, mixed> $stored
   *   What toArray() gave.
   *
   * @return self
   *   The connection.
   *
   * @throws \InvalidArgumentException
   *   When a value is missing.
   */
  public static function fromArray(#[\SensitiveParameter] array $stored): self {
    return new self(
      Stored::string($stored, 'clientId'),
      Stored::string($stored, 'accessToken'),
      Stored::string($stored, 'refreshToken'),
      (new \DateTimeImmutable('@' . Stored::int($stored, 'expiresAt'))),
    );
  }

  /**
   * Returns what a dump shows.
   *
   * @return array<string, mixed>
   *   The connection, its tokens hidden.
   */
  public function __debugInfo(): array {
    return [
      'clientId' => $this->clientId,
      'accessToken' => self::HIDDEN,
      'refreshToken' => self::HIDDEN,
      'expiresAt' => $this->expiresAt->format(\DateTimeInterface::ATOM),
    ];
  }

}
