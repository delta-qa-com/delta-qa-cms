<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\OAuth;

/**
 * Reads back what the CMS stored.
 *
 * A value that is missing is refused by the name of its key, never by its
 * value.
 *
 * @internal
 */
final class Stored {

  /**
   * Reads a string.
   *
   * @param array<array-key, mixed> $stored
   *   What the CMS stored, by key.
   * @param string $key
   *   The key of the value.
   *
   * @return string
   *   The value.
   */
  public static function string(#[\SensitiveParameter] array $stored, string $key): string {
    $value = $stored[$key] ?? NULL;
    if (!is_string($value) || $value === '') {
      throw new \InvalidArgumentException('The stored value ' . $key . ' is missing');
    }

    return $value;
  }

  /**
   * Reads an integer.
   *
   * @param array<array-key, mixed> $stored
   *   What the CMS stored, by key.
   * @param string $key
   *   The key of the value.
   *
   * @return int
   *   The value.
   */
  public static function int(#[\SensitiveParameter] array $stored, string $key): int {
    $value = $stored[$key] ?? NULL;
    if (!is_int($value)) {
      throw new \InvalidArgumentException('The stored value ' . $key . ' is missing');
    }

    return $value;
  }

}
