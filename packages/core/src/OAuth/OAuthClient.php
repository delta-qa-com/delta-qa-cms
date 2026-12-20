<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\Cms\Core\OAuth;

use DeltaQa\Cms\Core\Clock;
use DeltaQa\Cms\Core\Endpoint;
use DeltaQa\Cms\Core\Exception\AuthorizationResponseException;
use DeltaQa\Cms\Core\Exception\DeltaQaException;
use DeltaQa\Cms\Core\Exception\OAuthErrorException;
use DeltaQa\Cms\Core\Exception\UnexpectedResponseException;
use DeltaQa\Cms\Core\Http\HttpRequest;
use DeltaQa\Cms\Core\Http\HttpResponse;
use DeltaQa\Cms\Core\Http\HttpTransport;
use DeltaQa\Cms\Core\Json\JsonObject;

/**
 * Connects the site in one window: the site is a public OAuth 2.1 client of Delta-QA, registered by itself
 * (RFC 7591), its code protected by PKCE S256 (RFC 7636), its token asked for the CMS API (RFC 8707).
 *
 * The CMS draws the screens: {@see register()} once, {@see startAuthorization()} sends the browser of the
 * person to Delta-QA, {@see completeAuthorization()} reads its return and gives the {@see Connection} to keep.
 */
final class OAuthClient
{
    private const VERIFIER_BYTES = 32;

    private const STATE_BYTES = 16;

    private ?AuthorizationServer $server = null;

    public function __construct(
        private readonly Endpoint $endpoint,
        private readonly HttpTransport $transport,
        private readonly Clock $clock,
    ) {
    }

    /**
     * @throws DeltaQaException
     */
    public function server(): AuthorizationServer
    {
        if ($this->server === null) {
            $url = $this->endpoint->authorizationServerMetadataUrl;
            $response = $this->transport->send(new HttpRequest('GET', $url, ['Accept' => 'application/json']));
            if ($response->status !== 200) {
                throw new UnexpectedResponseException(
                    sprintf('The description of the authorization server answered %d', $response->status),
                    $response->status,
                );
            }
            $this->server = AuthorizationServer::fromJson(JsonObject::fromBody($response), $response->status);
        }

        return $this->server;
    }

    /**
     * Registers the site as a client of Delta-QA. The CMS keeps the identifier: a client registers once.
     *
     * @param string $clientName  the name the consent screen shows: the name of the site
     * @param string $redirectUri the page of the extension in the admin, where the browser comes back
     *
     * @return string the client identifier
     *
     * @throws DeltaQaException
     */
    public function register(string $clientName, string $redirectUri): string
    {
        $body = json_encode([
            'client_name' => $clientName,
            'redirect_uris' => [$redirectUri],
            'grant_types' => ['authorization_code', 'refresh_token'],
            'response_types' => ['code'],
            'token_endpoint_auth_method' => 'none',
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $response = $this->transport->send(new HttpRequest(
            'POST',
            $this->server()->registrationEndpoint,
            ['Accept' => 'application/json', 'Content-Type' => 'application/json'],
            $body,
        ));

        return JsonObject::fromBody(self::expected($response, 201, 'The registration'))->string('client_id');
    }

    /**
     * Starts an authorization: a fresh `state` and PKCE verifier, and the address the browser goes to.
     *
     * @throws DeltaQaException
     */
    public function startAuthorization(string $clientId, string $redirectUri): PendingAuthorization
    {
        $state = self::base64Url(random_bytes(self::STATE_BYTES));
        $verifier = self::base64Url(random_bytes(self::VERIFIER_BYTES));
        $query = http_build_query([
            'response_type' => 'code',
            'client_id' => $clientId,
            'redirect_uri' => $redirectUri,
            'code_challenge' => self::challenge($verifier),
            'code_challenge_method' => 'S256',
            'state' => $state,
            'resource' => $this->endpoint->resource(),
        ], '', '&', PHP_QUERY_RFC3986);
        $authorize = $this->server()->authorizationEndpoint;

        return new PendingAuthorization(
            $clientId,
            $redirectUri,
            $state,
            $verifier,
            $authorize . (str_contains($authorize, '?') ? '&' : '?') . $query,
        );
    }

    /**
     * Reads the return of the browser and exchanges its code for the connection.
     *
     * @param array<array-key, mixed> $query the query of the return address, as the CMS received it
     *
     * @throws OAuthErrorException            when the person refused, or the server refused the code
     * @throws AuthorizationResponseException when the return is not the one of this authorization
     * @throws DeltaQaException
     */
    public function completeAuthorization(PendingAuthorization $pending, array $query): Connection
    {
        $error = $query['error'] ?? null;
        if (is_string($error)) {
            $description = $query['error_description'] ?? null;
            throw new OAuthErrorException($error, is_string($description) ? $description : null);
        }
        $state = $query['state'] ?? null;
        if (!is_string($state) || !hash_equals($pending->state, $state)) {
            throw new AuthorizationResponseException('The return carries another state than the authorization this site started');
        }
        $server = $this->server();
        if ($server->returnsIssuer && ($query['iss'] ?? null) !== $server->issuer) {
            throw new AuthorizationResponseException('The return does not name the issuer of the authorization server');
        }
        $code = $query['code'] ?? null;
        if (!is_string($code) || $code === '') {
            throw new AuthorizationResponseException('The return carries no code');
        }

        return $this->token($pending->clientId, [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $pending->redirectUri,
            'client_id' => $pending->clientId,
            'code_verifier' => $pending->codeVerifier,
            'resource' => $this->endpoint->resource(),
        ]);
    }

    /**
     * Renews the access token of a connection by its refresh token.
     *
     * @throws OAuthErrorException when the server refuses the refresh token: the connection was withdrawn
     * @throws DeltaQaException
     */
    public function refresh(Connection $connection): Connection
    {
        return $this->token($connection->clientId, [
            'grant_type' => 'refresh_token',
            'refresh_token' => $connection->refreshToken,
            'client_id' => $connection->clientId,
            'resource' => $this->endpoint->resource(),
        ]);
    }

    /**
     * Withdraws the connection at Delta-QA (RFC 7009): the site is disconnected.
     *
     * @throws DeltaQaException
     */
    public function revoke(Connection $connection): void
    {
        $endpoint = $this->server()->revocationEndpoint;
        if ($endpoint === null) {
            throw new UnexpectedResponseException('The authorization server declares no revocation endpoint', 200);
        }
        self::expected($this->transport->send(self::form($endpoint, [
            'token' => $connection->refreshToken,
            'token_type_hint' => 'refresh_token',
            'client_id' => $connection->clientId,
        ])), 200, 'The revocation');
    }

    /**
     * @param array<string, string> $parameters
     */
    private function token(string $clientId, #[\SensitiveParameter] array $parameters): Connection
    {
        $response = $this->transport->send(self::form($this->server()->tokenEndpoint, $parameters));
        $token = JsonObject::fromBody(self::expected($response, 200, 'The token request'));
        if (strcasecmp($token->string('token_type'), 'Bearer') !== 0) {
            throw new UnexpectedResponseException('The token is not a Bearer token', $response->status);
        }

        return new Connection(
            $clientId,
            $token->string('access_token'),
            $token->string('refresh_token'),
            $this->clock->now()->modify('+' . $token->int('expires_in') . ' seconds'),
        );
    }

    /**
     * @param array<string, string> $parameters
     */
    private static function form(string $url, #[\SensitiveParameter] array $parameters): HttpRequest
    {
        return new HttpRequest(
            'POST',
            $url,
            ['Accept' => 'application/json', 'Content-Type' => 'application/x-www-form-urlencoded'],
            http_build_query($parameters, '', '&', PHP_QUERY_RFC3986),
        );
    }

    private static function expected(HttpResponse $response, int $status, string $what): HttpResponse
    {
        if ($response->status === $status) {
            return $response;
        }
        if ($response->status === 400 || $response->status === 401) {
            $error = JsonObject::fromBody($response);
            throw new OAuthErrorException($error->string('error'), $error->optionalString('error_description'));
        }

        throw new UnexpectedResponseException(sprintf('%s answered %d', $what, $response->status), $response->status);
    }

    private static function challenge(string $verifier): string
    {
        return self::base64Url(hash('sha256', $verifier, true));
    }

    private static function base64Url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
