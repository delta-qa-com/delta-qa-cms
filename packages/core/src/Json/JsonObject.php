<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Json;

use DeltaQa\Cms\Core\Exception\UnexpectedResponseException;
use DeltaQa\Cms\Core\Http\HttpResponse;

/**
 * A JSON object of an answer, read field by field: a mandatory field missing, or of another type, raises
 * {@see UnexpectedResponseException} naming it. A field the core does not know is ignored, as the contract
 * asks.
 *
 * @internal
 */
final class JsonObject
{
    /**
     * @param array<array-key, mixed> $values
     */
    private function __construct(private readonly array $values, private readonly string $path, private readonly int $status)
    {
    }

    public static function fromBody(HttpResponse $response): self
    {
        return self::objectAt(self::decode($response), '$', $response->status);
    }

    /**
     * @return list<self>
     */
    public static function listFromBody(HttpResponse $response): array
    {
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

    public function string(string $key): string
    {
        $value = $this->required($key);
        if (!is_string($value)) {
            throw $this->wrongType($key, 'a string');
        }

        return $value;
    }

    public function optionalString(string $key): ?string
    {
        return array_key_exists($key, $this->values) && $this->values[$key] !== null ? $this->string($key) : null;
    }

    /**
     * @return list<string>
     */
    public function stringList(string $key): array
    {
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

    public function int(string $key): int
    {
        $value = $this->required($key);
        if (!is_int($value)) {
            throw $this->wrongType($key, 'an integer');
        }

        return $value;
    }

    public function bool(string $key): bool
    {
        $value = $this->required($key);
        if (!is_bool($value)) {
            throw $this->wrongType($key, 'a boolean');
        }

        return $value;
    }

    public function dateTime(string $key): \DateTimeImmutable
    {
        $value = $this->string($key);
        try {
            return new \DateTimeImmutable($value);
        } catch (\Exception $e) {
            throw new UnexpectedResponseException(
                sprintf('The field %s.%s is not a date-time: %s', $this->path, $key, $value),
                $this->status,
                $e,
            );
        }
    }

    public function object(string $key): self
    {
        return self::objectAt($this->required($key), $this->path . '.' . $key, $this->status);
    }

    public function optionalObject(string $key): ?self
    {
        return array_key_exists($key, $this->values) && $this->values[$key] !== null ? $this->object($key) : null;
    }

    /**
     * @return array<string, mixed> the object as it came, its keys as strings
     */
    public function toArray(): array
    {
        $copy = [];
        foreach ($this->values as $key => $value) {
            $copy[(string) $key] = $value;
        }

        return $copy;
    }

    private function required(string $key): mixed
    {
        if (!array_key_exists($key, $this->values)) {
            throw new UnexpectedResponseException(
                sprintf('The answer has no field %s.%s', $this->path, $key),
                $this->status,
            );
        }

        return $this->values[$key];
    }

    private function wrongType(string $key, string $expected): UnexpectedResponseException
    {
        return new UnexpectedResponseException(
            sprintf('The field %s.%s is not %s', $this->path, $key, $expected),
            $this->status,
        );
    }

    private static function decode(HttpResponse $response): mixed
    {
        try {
            return json_decode($response->body, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new UnexpectedResponseException(
                sprintf('The answer %d is not JSON', $response->status),
                $response->status,
                $e,
            );
        }
    }

    private static function objectAt(mixed $value, string $path, int $status): self
    {
        if (!is_array($value) || ($value !== [] && array_is_list($value))) {
            throw new UnexpectedResponseException(sprintf('The field %s is not a JSON object', $path), $status);
        }

        return new self($value, $path, $status);
    }
}
