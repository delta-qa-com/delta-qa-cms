<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Exception;

use DeltaQa\Cms\Core\Failure\FailureKind;

/**
 * The authorization server answered an OAuth error.
 *
 * It answered one to a request (RFC 6749, RFC 7591), or sent the browser back
 * with one: access_denied, when the person refused.
 */
final class OAuthErrorException extends DeltaQaException {

  public function __construct(public readonly string $error, public readonly ?string $description) {
    parent::__construct('The authorization server answered ' . $error
      . ($description === NULL ? '' : ': ' . $description));
  }

  /**
   * {@inheritdoc}
   */
  public function kind(): FailureKind {
    return in_array($this->error, ['temporarily_unavailable', 'server_error'], TRUE) ? FailureKind::Passing : FailureKind::Refused;
  }

  /**
   * Whether the server no longer knows the connection, or its client.
   *
   * The refresh token expired, was used or was withdrawn.
   */
  public function refusesTheConnection(): bool {
    return in_array($this->error, ['invalid_grant', 'invalid_client', 'unauthorized_client'], TRUE);
  }

}
