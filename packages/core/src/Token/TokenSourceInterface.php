<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Token;

/**
 * Gives the bearer token of a call.
 *
 * It is the access token of the connection a person gave the site, or the API
 * key of a workspace.
 *
 * @see \DeltaQa\Cms\Core\OAuth\OAuthTokenSource
 * @see \DeltaQa\Cms\Core\Token\ApiKey
 */
interface TokenSourceInterface {

  /**
   * Returns the token of the next call.
   *
   * @throws \DeltaQa\Cms\Core\Exception\DeltaQaException
   *   When no token can be given: the site is not connected, or the renewal is
   *   refused.
   */
  public function accessToken(): string;

  /**
   * Replaces a token Delta-QA has just refused before its time.
   *
   * After it, accessToken() gives another one.
   *
   * @param string $refused
   *   The token Delta-QA refused, as expired or unknown.
   *
   * @return bool
   *   FALSE when this source has no other token to give.
   *
   * @throws \DeltaQa\Cms\Core\Exception\DeltaQaException
   *   When the token cannot be renewed.
   */
  public function renew(#[\SensitiveParameter] string $refused): bool;

}
