<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\Cms\Core\OAuth;

/**
 * The connection a person gave the site on a workspace: the client the site registered, and its tokens. One
 * access token reaches every site of the workspace. Its tokens never show in a dump.
 */
final class Connection
{
    private const HIDDEN = '[hidden]';

    public function __construct(
        public readonly string $clientId,
        #[\SensitiveParameter] public readonly string $accessToken,
        #[\SensitiveParameter] public readonly string $refreshToken,
        public readonly \DateTimeImmutable $expiresAt,
    ) {
    }

    /**
     * @return bool whether the access token is expired at this moment, or will be within the margin
     */
    public function expiresBefore(\DateTimeImmutable $moment): bool
    {
        return $this->expiresAt <= $moment;
    }

    /**
     * @return array{clientId: string, accessToken: string, refreshToken: string, expiresAt: int} what the CMS stores
     */
    public function toArray(): array
    {
        return [
            'clientId' => $this->clientId,
            'accessToken' => $this->accessToken,
            'refreshToken' => $this->refreshToken,
            'expiresAt' => $this->expiresAt->getTimestamp(),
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
            Stored::string($stored, 'accessToken'),
            Stored::string($stored, 'refreshToken'),
            (new \DateTimeImmutable('@' . Stored::int($stored, 'expiresAt'))),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'clientId' => $this->clientId,
            'accessToken' => self::HIDDEN,
            'refreshToken' => self::HIDDEN,
            'expiresAt' => $this->expiresAt->format(\DateTimeInterface::ATOM),
        ];
    }
}
