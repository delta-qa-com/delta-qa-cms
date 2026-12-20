<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Http;

/**
 * An HTTP request the core asks a transport to send. Its `Authorization` header never shows in a dump.
 */
final class HttpRequest
{
    private const HIDDEN = '[hidden]';

    /** @var array<string, string> */
    public readonly array $headers;

    /**
     * @param non-empty-string      $method  `GET`, `POST`, `PUT`
     * @param array<string, string> $headers by their name; `Content-Length` is set here for a request with a body
     */
    public function __construct(
        public readonly string $method,
        public readonly string $url,
        #[\SensitiveParameter] array $headers,
        public readonly ?string $body = null,
    ) {
        if ($body !== null || in_array($method, ['POST', 'PUT', 'PATCH'], true)) {
            $headers['Content-Length'] = (string) strlen($body ?? '');
        }
        $this->headers = $headers;
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'method' => $this->method,
            'url' => $this->url,
            'headers' => self::withoutSecrets($this->headers),
            'body' => $this->body,
        ];
    }

    /**
     * @param array<string, string> $headers
     *
     * @return array<string, string> the headers, the value of `Authorization` hidden
     */
    public static function withoutSecrets(array $headers): array
    {
        foreach ($headers as $name => $value) {
            if (strcasecmp($name, 'Authorization') === 0) {
                $headers[$name] = self::HIDDEN;
            }
        }

        return $headers;
    }
}
