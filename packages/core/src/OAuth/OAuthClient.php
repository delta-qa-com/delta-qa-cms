<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\OAuth;

use DeltaQa\Cms\Core\ClockInterface;
use DeltaQa\Cms\Core\Endpoint;
use DeltaQa\Cms\Core\Exception\AuthorizationResponseException;
use DeltaQa\Cms\Core\Exception\OAuthErrorException;
use DeltaQa\Cms\Core\Exception\UnexpectedResponseException;
use DeltaQa\Cms\Core\Http\HttpRequest;
use DeltaQa\Cms\Core\Http\HttpResponse;
use DeltaQa\Cms\Core\Http\HttpTransportInterface;
use DeltaQa\Cms\Core\Json\JsonBody;
use DeltaQa\Cms\Core\Json\JsonObject;
use DeltaQa\Cms\Core\Model\Text;

/**
 * Connects the site in one window.
 *
 * The site is a public OAuth 2.1 client of Delta-QA. It registers by itself
 * (RFC 7591), its code is protected by PKCE with S256 (RFC 7636), and its token
 * is asked for the CMS API (RFC 8707).
 *
 * The CMS draws the screens. It calls register(), then startAuthorization(),
 * which gives the address the browser of the person goes to;
 * completeAuthorization() then reads its return, and gives the connection to
 * keep.
 */
final class OAuthClient {

  /**
   * The longest name this extension registers: a longer one is sent cut.
   */
  public const MAX_CLIENT_NAME = 100;

  private const VERIFIER_BYTES = 32;

  private const STATE_BYTES = 16;

  /**
   * What the authorization server said of itself, once it is asked.
   */
  private ?AuthorizationServer $server = NULL;

  public function __construct(
    private readonly Endpoint $endpoint,
    private readonly HttpTransportInterface $transport,
    private readonly ClockInterface $clock,
  ) {
  }

  /**
   * Asks the authorization server for its endpoints, once.
   *
   * @throws \DeltaQa\Cms\Core\Exception\DeltaQaException
   *   When it cannot be asked.
   */
  public function server(): AuthorizationServer {
    if ($this->server === NULL) {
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
   * Registers the site as a client of Delta-QA, for one authorization.
   *
   * Its identifier is never kept for a later one.
   *
   * @param string $clientName
   *   The name the consent screen shows: the one of the site.
   * @param string $redirectUri
   *   The page of the extension in the admin, where the browser comes back.
   *
   * @return string
   *   The identifier of the client.
   *
   * @throws \DeltaQa\Cms\Core\Exception\DeltaQaException
   *   When Delta-QA refuses the client, or cannot be reached.
   */
  public function register(string $clientName, string $redirectUri): string {
    $body = JsonBody::of([
      'client_name' => Text::atMost($clientName, self::MAX_CLIENT_NAME),
      'redirect_uris' => [$redirectUri],
      'grant_types' => ['authorization_code', 'refresh_token'],
      'response_types' => ['code'],
      'token_endpoint_auth_method' => 'none',
    ]);
    $response = $this->transport->send(new HttpRequest(
      'POST',
      $this->server()->registrationEndpoint,
      ['Accept' => 'application/json', 'Content-Type' => 'application/json'],
      $body,
    ));

    return JsonObject::fromBody(self::expected($response, 201, 'The registration'))->string('client_id');
  }

  /**
   * Starts an authorization, with a fresh state and a fresh PKCE verifier.
   *
   * @param string $clientId
   *   The client the site has just registered.
   * @param string $redirectUri
   *   The page of the extension in the admin, where the browser comes back.
   *
   * @return \DeltaQa\Cms\Core\OAuth\PendingAuthorization
   *   The authorization, with the address the browser goes to.
   *
   * @throws \DeltaQa\Cms\Core\Exception\DeltaQaException
   *   When the authorization server cannot be asked for its endpoints.
   */
  public function startAuthorization(string $clientId, string $redirectUri): PendingAuthorization {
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
   * Reads the return of the browser, and exchanges its code.
   *
   * @param \DeltaQa\Cms\Core\OAuth\PendingAuthorization $pending
   *   The authorization this site started.
   * @param array<array-key, mixed> $query
   *   The query of the return address, as the CMS received it.
   *
   * @return \DeltaQa\Cms\Core\OAuth\Connection
   *   The connection the person gave.
   *
   * @throws \DeltaQa\Cms\Core\Exception\OAuthErrorException
   *   When the person refused, or when the server refused the code.
   * @throws \DeltaQa\Cms\Core\Exception\AuthorizationResponseException
   *   When the return is not the one of this authorization.
   * @throws \DeltaQa\Cms\Core\Exception\DeltaQaException
   *   When the code cannot be exchanged.
   */
  public function completeAuthorization(PendingAuthorization $pending, array $query): Connection {
    $state = $query['state'] ?? NULL;
    if (!is_string($state) || !hash_equals($pending->state, $state)) {
      throw new AuthorizationResponseException('The return carries another state than the authorization this site started');
    }
    $error = $query['error'] ?? NULL;
    if (is_string($error)) {
      $description = $query['error_description'] ?? NULL;
      throw new OAuthErrorException($error, is_string($description) ? $description : NULL);
    }
    $server = $this->server();
    if ($server->returnsIssuer && ($query['iss'] ?? NULL) !== $server->issuer) {
      throw new AuthorizationResponseException('The return does not name the issuer of the authorization server');
    }
    $code = $query['code'] ?? NULL;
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
   * @param \DeltaQa\Cms\Core\OAuth\Connection $connection
   *   The connection to renew.
   *
   * @return \DeltaQa\Cms\Core\OAuth\Connection
   *   The connection to keep in its place.
   *
   * @throws \DeltaQa\Cms\Core\Exception\OAuthErrorException
   *   When the server refuses the refresh token: it was used, withdrawn, or has
   *   expired.
   * @throws \DeltaQa\Cms\Core\Exception\DeltaQaException
   *   When the server cannot be reached.
   */
  public function refresh(Connection $connection): Connection {
    return $this->token($connection->clientId, [
      'grant_type' => 'refresh_token',
      'refresh_token' => $connection->refreshToken,
      'client_id' => $connection->clientId,
      'resource' => $this->endpoint->resource(),
    ]);
  }

  /**
   * Withdraws the connection at Delta-QA (RFC 7009).
   *
   * @throws \DeltaQa\Cms\Core\Exception\DeltaQaException
   *   When it could not be withdrawn.
   */
  public function revoke(Connection $connection): void {
    $endpoint = $this->server()->revocationEndpoint;
    if ($endpoint === NULL) {
      throw new UnexpectedResponseException('The authorization server declares no revocation endpoint', 200);
    }
    self::expected($this->transport->send(self::form($endpoint, [
      'token' => $connection->refreshToken,
      'token_type_hint' => 'refresh_token',
      'client_id' => $connection->clientId,
    ])), 200, 'The revocation');
  }

  /**
   * Asks for the tokens of a client.
   *
   * @param string $clientId
   *   The client.
   * @param array<string, string> $parameters
   *   The parameters of the request, by name.
   *
   * @return \DeltaQa\Cms\Core\OAuth\Connection
   *   The connection of the client.
   */
  private function token(string $clientId, #[\SensitiveParameter] array $parameters): Connection {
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
   * Returns the request that sends a form.
   *
   * @param string $url
   *   Where the form goes.
   * @param array<string, string> $parameters
   *   The fields of the form, by name.
   *
   * @return \DeltaQa\Cms\Core\Http\HttpRequest
   *   The request.
   */
  private static function form(string $url, #[\SensitiveParameter] array $parameters): HttpRequest {
    return new HttpRequest(
      'POST',
      $url,
      ['Accept' => 'application/json', 'Content-Type' => 'application/x-www-form-urlencoded'],
      http_build_query($parameters, '', '&', PHP_QUERY_RFC3986),
    );
  }

  /**
   * Returns an answer of this status, or raises what the server refused.
   */
  private static function expected(HttpResponse $response, int $status, string $what): HttpResponse {
    if ($response->status === $status) {
      return $response;
    }
    if ($response->status === 400 || $response->status === 401) {
      $error = JsonObject::fromBody($response);
      throw new OAuthErrorException($error->string('error'), $error->optionalString('error_description'));
    }

    throw new UnexpectedResponseException(sprintf('%s answered %d', $what, $response->status), $response->status);
  }

  /**
   * Returns the PKCE challenge of a verifier (S256).
   */
  private static function challenge(string $verifier): string {
    return self::base64Url(hash('sha256', $verifier, TRUE));
  }

  /**
   * Writes bytes in the base64 an address can carry.
   */
  private static function base64Url(string $bytes): string {
    return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
  }

}
