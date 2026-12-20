<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\Cms\Core\OAuth;

/**
 * An authorization the site started: the browser of the person goes to {@see $authorizationUrl}. The CMS keeps
 * it — for the person who started it only, a few minutes — until the browser comes back to the return address.
 * Its PKCE verifier never shows in a dump.
 */
final class PendingAuthorization
{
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
     * What the CMS stores until the browser comes back.
     *
     * @return array{clientId: string, redirectUri: string, state: string, codeVerifier: string, authorizationUrl: string}
     */
    public function toArray(): array
    {
        return [
            'clientId' => $this->clientId,
            'redirectUri' => $this->redirectUri,
            'state' => $this->state,
            'codeVerifier' => $this->codeVerifier,
            'authorizationUrl' => $this->authorizationUrl,
        ];
    }

    /**
     * @param array<array-key, mixed> $stored what {@see toArray()} gave
     *
     * @throws \InvalidArgumentException when a value is missing
     */
    public static function fromArray(#[\SensitiveParameter] array $stored): self
    {
        return new self(
            Stored::string($stored, 'clientId'),
            Stored::string($stored, 'redirectUri'),
            Stored::string($stored, 'state'),
            Stored::string($stored, 'codeVerifier'),
            Stored::string($stored, 'authorizationUrl'),
        );
    }

    /**
     * @return array<string, string>
     */
    public function __debugInfo(): array
    {
        return ['codeVerifier' => self::HIDDEN] + $this->toArray();
    }
}
