<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Token;

/**
 * An API key of a workspace, for a site linked without the window.
 *
 * It never shows in a dump.
 */
final class ApiKey implements TokenSourceInterface {

  public function __construct(#[\SensitiveParameter] private readonly string $key) {
    if ($key === '') {
      throw new \InvalidArgumentException('An API key is not empty');
    }
  }

  /**
   * {@inheritdoc}
   */
  public function accessToken(): string {
    return $this->key;
  }

  /**
   * {@inheritdoc}
   */
  public function renew(#[\SensitiveParameter] string $refused): bool {
    return FALSE;
  }

  /**
   * Returns what a dump shows.
   *
   * @return array<string, string>
   *   The key hidden.
   */
  public function __debugInfo(): array {
    return ['key' => '[hidden]'];
  }

}
