<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\Cms\Core\OAuth;

use DeltaQa\Cms\Core\Exception\UnexpectedResponseException;
use DeltaQa\Cms\Core\Json\JsonObject;

/**
 * What the authorization server says of itself (RFC 8414): its endpoints.
 */
final class AuthorizationServer
{
    public function __construct(
        public readonly string $issuer,
        public readonly string $authorizationEndpoint,
        public readonly string $tokenEndpoint,
        public readonly string $registrationEndpoint,
        public readonly ?string $revocationEndpoint,
        public readonly bool $returnsIssuer,
    ) {
    }

    /**
     * @internal
     *
     * @throws UnexpectedResponseException when a mandatory endpoint is missing, or the server cannot do PKCE S256
     */
    public static function fromJson(JsonObject $json, int $status): self
    {
        $methods = $json->toArray()['code_challenge_methods_supported'] ?? null;
        if (!is_array($methods) || !in_array('S256', $methods, true)) {
            throw new UnexpectedResponseException('The authorization server does not declare PKCE S256', $status);
        }
        $returnsIssuer = $json->toArray()['authorization_response_iss_parameter_supported'] ?? false;

        return new self(
            $json->string('issuer'),
            $json->string('authorization_endpoint'),
            $json->string('token_endpoint'),
            $json->string('registration_endpoint'),
            $json->optionalString('revocation_endpoint'),
            $returnsIssuer === true,
        );
    }
}
