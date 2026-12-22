<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\OAuth;

use DeltaQa\Cms\Core\Exception\UnexpectedResponseException;
use DeltaQa\Cms\Core\Json\JsonObject;

/**
 * What the authorization server says of itself (RFC 8414): its endpoints.
 */
final class AuthorizationServer {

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
   * Reads what the server says of itself.
   *
   * @param \DeltaQa\Cms\Core\Json\JsonObject $json
   *   The description of the server.
   * @param int $status
   *   The HTTP status it came with.
   *
   * @return self
   *   Its endpoints.
   *
   * @throws \DeltaQa\Cms\Core\Exception\UnexpectedResponseException
   *   When a mandatory endpoint is missing, or when the server cannot do PKCE
   *   with S256.
   *
   * @internal
   */
  public static function fromJson(JsonObject $json, int $status): self {
    $methods = $json->toArray()['code_challenge_methods_supported'] ?? NULL;
    if (!is_array($methods) || !in_array('S256', $methods, TRUE)) {
      throw new UnexpectedResponseException('The authorization server does not declare PKCE S256', $status);
    }
    $returnsIssuer = $json->toArray()['authorization_response_iss_parameter_supported'] ?? FALSE;

    return new self(
      $json->string('issuer'),
      $json->webAddress('authorization_endpoint'),
      $json->webAddress('token_endpoint'),
      $json->webAddress('registration_endpoint'),
      $json->optionalString('revocation_endpoint') === NULL ? NULL : $json->webAddress('revocation_endpoint'),
      $returnsIssuer === TRUE,
    );
  }

}
