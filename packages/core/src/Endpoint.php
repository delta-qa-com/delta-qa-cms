<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core;

/**
 * Where Delta-QA answers: its API, and what describes its authorization.
 *
 * It is the service of Delta-QA by default. An On-Premise installation names
 * its own address.
 */
final class Endpoint {

  public const SAAS_URL = 'https://app.delta-qa.com';

  private const API_PATH = '/api/cms/v1';

  private const AUTHORIZATION_SERVER_METADATA_PATH = '/.well-known/oauth-authorization-server';

  /**
   * The address of the CMS API, without a final slash.
   */
  public readonly string $apiBaseUrl;

  /**
   * The address of what describes the authorization server.
   */
  public readonly string $authorizationServerMetadataUrl;

  /**
   * Constructs a new Endpoint object.
   *
   * @param string $apiBaseUrl
   *   The address of the CMS API, which ends with /api/cms/v1.
   * @param string $authorizationServerMetadataUrl
   *   The address of what describes the authorization server (RFC 8414).
   *
   * @throws \InvalidArgumentException
   *   When one of them is not an absolute http or https address.
   */
  public function __construct(string $apiBaseUrl, string $authorizationServerMetadataUrl) {
    $this->apiBaseUrl = self::absolute($apiBaseUrl);
    $this->authorizationServerMetadataUrl = self::absolute($authorizationServerMetadataUrl);
  }

  /**
   * Returns the endpoint of the Delta-QA whose screens are at this address.
   *
   * @param string $appUrl
   *   The address of the screens. The one of the service is
   *   https://app.delta-qa.com.
   */
  public static function forApp(string $appUrl): self {
    $app = self::absolute($appUrl);

    return new self($app . self::API_PATH, $app . self::AUTHORIZATION_SERVER_METADATA_PATH);
  }

  /**
   * Returns the endpoint of the service of Delta-QA.
   */
  public static function saas(): self {
    return self::forApp(self::SAAS_URL);
  }

  /**
   * Returns the resource an access token is asked for (RFC 8707).
   *
   * It is the CMS API itself.
   */
  public function resource(): string {
    return $this->apiBaseUrl;
  }

  /**
   * Returns an address without its final slash, or refuses it.
   */
  private static function absolute(string $url): string {
    $scheme = parse_url($url, PHP_URL_SCHEME);
    $host = parse_url($url, PHP_URL_HOST);
    if (!in_array($scheme, ['http', 'https'], TRUE) || !is_string($host) || $host === '') {
      throw new \InvalidArgumentException('Not an absolute http or https address: ' . $url);
    }

    return rtrim($url, '/');
  }

}
