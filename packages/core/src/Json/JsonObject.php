<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Json;

use DeltaQa\Cms\Core\Exception\UnexpectedResponseException;
use DeltaQa\Cms\Core\Http\HttpResponse;

/**
 * A JSON object of an answer, read field by field.
 *
 * A mandatory field that is missing, or of another type, raises an
 * UnexpectedResponseException that names it. A field the core does not know is
 * ignored, as the contract asks.
 *
 * @internal
 */
final class JsonObject {

  /**
   * Constructs a new JsonObject object.
   *
   * @param array<array-key, mixed> $values
   *   The fields, by name.
   * @param string $path
   *   Where the object is in the answer, for a failure to name it.
   * @param int $status
   *   The HTTP status of the answer.
   */
  private function __construct(private readonly array $values, private readonly string $path, private readonly int $status) {
  }

  /**
   * Reads the object an answer holds.
   */
  public static function fromBody(HttpResponse $response): self {
    return self::objectAt(self::decode($response), '$', $response->status);
  }

  /**
   * Reads the list of objects an answer holds.
   *
   * @param \DeltaQa\Cms\Core\Http\HttpResponse $response
   *   The answer.
   *
   * @return list<self>
   *   The objects, in order.
   */
  public static function listFromBody(HttpResponse $response): array {
    $decoded = self::decode($response);
    if (!is_array($decoded) || !array_is_list($decoded)) {
      throw new UnexpectedResponseException('The answer is not a JSON array', $response->status);
    }
    $objects = [];
    foreach ($decoded as $index => $value) {
      $objects[] = self::objectAt($value, '$[' . $index . ']', $response->status);
    }

    return $objects;
  }

  /**
   * Reads a mandatory string.
   */
  public function string(string $key): string {
    $value = $this->required($key);
    if (!is_string($value)) {
      throw $this->wrongType($key, 'a string');
    }

    return $value;
  }

  /**
   * Reads a string that may be absent, or null.
   */
  public function optionalString(string $key): ?string {
    return array_key_exists($key, $this->values) && $this->values[$key] !== NULL ? $this->string($key) : NULL;
  }

  /**
   * Reads a mandatory list of strings.
   *
   * @param string $key
   *   The name of the field.
   *
   * @return list<string>
   *   The strings, in order.
   */
  public function stringList(string $key): array {
    $value = $this->required($key);
    if (!is_array($value) || !array_is_list($value)) {
      throw $this->wrongType($key, 'a JSON array');
    }
    $strings = [];
    foreach ($value as $index => $item) {
      if (!is_string($item)) {
        throw $this->wrongType($key . '[' . $index . ']', 'a string');
      }
      $strings[] = $item;
    }

    return $strings;
  }

  /**
   * Reads a mandatory integer.
   */
  public function int(string $key): int {
    $value = $this->required($key);
    if (!is_int($value)) {
      throw $this->wrongType($key, 'an integer');
    }

    return $value;
  }

  /**
   * Reads a mandatory boolean.
   */
  public function bool(string $key): bool {
    $value = $this->required($key);
    if (!is_bool($value)) {
      throw $this->wrongType($key, 'a boolean');
    }

    return $value;
  }

  /**
   * Reads a mandatory date and time.
   */
  public function dateTime(string $key): \DateTimeImmutable {
    $value = $this->string($key);
    try {
      return new \DateTimeImmutable($value);
    }
    catch (\Exception $e) {
      throw new UnexpectedResponseException(
        sprintf('The field %s.%s is not a date-time: %s', $this->path, $key, $value),
        $this->status,
        $e,
          );
    }
  }

  /**
   * Reads the mandatory address of a page a browser opens.
   *
   * It is an http or https address, never one of another scheme, as
   * javascript:.
   */
  public function webAddress(string $key): string {
    $value = $this->string($key);
    if (preg_match('~^https?://[^/]~i', $value) !== 1) {
      throw $this->wrongType($key, 'an http or https address');
    }

    return $value;
  }

  /**
   * Reads a mandatory object.
   */
  public function object(string $key): self {
    return self::objectAt($this->required($key), $this->path . '.' . $key, $this->status);
  }

  /**
   * Reads an object that may be absent, or null.
   */
  public function optionalObject(string $key): ?self {
    return array_key_exists($key, $this->values) && $this->values[$key] !== NULL ? $this->object($key) : NULL;
  }

  /**
   * Returns the object as it came.
   *
   * @return array<string, mixed>
   *   Its fields, by name.
   */
  public function toArray(): array {
    $copy = [];
    foreach ($this->values as $key => $value) {
      $copy[(string) $key] = $value;
    }

    return $copy;
  }

  /**
   * Returns the value of a field, or refuses the answer without it.
   */
  private function required(string $key): mixed {
    if (!array_key_exists($key, $this->values)) {
      throw new UnexpectedResponseException(
        sprintf('The answer has no field %s.%s', $this->path, $key),
        $this->status,
      );
    }

    return $this->values[$key];
  }

  /**
   * Returns the failure of a field of another type.
   */
  private function wrongType(string $key, string $expected): UnexpectedResponseException {
    return new UnexpectedResponseException(
      sprintf('The field %s.%s is not %s', $this->path, $key, $expected),
      $this->status,
    );
  }

  /**
   * Reads the JSON of an answer.
   */
  private static function decode(HttpResponse $response): mixed {
    try {
      return json_decode($response->body, TRUE, 32, JSON_THROW_ON_ERROR);
    }
    catch (\JsonException $e) {
      throw new UnexpectedResponseException(
        sprintf('The answer %d is not JSON', $response->status),
        $response->status,
        $e,
          );
    }
  }

  /**
   * Returns an object of the answer, or refuses what is not one.
   */
  private static function objectAt(mixed $value, string $path, int $status): self {
    if (!is_array($value) || ($value !== [] && array_is_list($value))) {
      throw new UnexpectedResponseException(sprintf('The field %s is not a JSON object', $path), $status);
    }

    return new self($value, $path, $status);
  }

}
