<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\OAuth;

use DeltaQa\Cms\Core\ClockInterface;
use DeltaQa\Cms\Core\Exception\ConnectionLostException;
use DeltaQa\Cms\Core\Exception\OAuthErrorException;
use DeltaQa\Cms\Core\Http\HttpTransportInterface;
use DeltaQa\Cms\Core\Link\Unlinked;
use DeltaQa\Cms\Core\Token\TokenSourceInterface;

/**
 * The access token of the stored connection, renewed when it expires.
 *
 * It is renewed, and the renewal stored, when it expires within a minute.
 *
 * Two processes of the CMS, a page of the admin and the deferred task, may
 * renew at the same time: only one of them gets the new connection. The other
 * reads what the first stored, and waits for it as long as the first may wait
 * for its answer. The connection is lost only when nothing new comes. What
 * another process stored, or forgot, during a renewal is never replaced by it.
 */
final class OAuthTokenSource implements TokenSourceInterface {

  private const MARGIN = '+60 seconds';

  public function __construct(
    private readonly ConnectionStoreInterface $store,
    private readonly OAuthClient $client,
    private readonly ClockInterface $clock,
  ) {
  }

  /**
   * {@inheritdoc}
   */
  public function accessToken(): string {
    // A cache may still say absent what another process has just stored.
    $connection = self::present($this->store->load() ?? $this->store->reload());
    if ($this->expires($connection)) {
      $connection = self::present($this->store->reload());
    }
    if ($this->expires($connection)) {
      $connection = $this->renewed($connection);
    }

    return $connection->accessToken;
  }

  /**
   * {@inheritdoc}
   */
  public function renew(#[\SensitiveParameter] string $refused): bool {
    $connection = self::present($this->store->reload());
    if ($connection->accessToken === $refused) {
      $this->renewed($connection);
    }

    return TRUE;
  }

  /**
   * Renews a connection, and stores the renewal.
   *
   * @param \DeltaQa\Cms\Core\OAuth\Connection $stale
   *   The connection whose token expires, or is refused.
   *
   * @return \DeltaQa\Cms\Core\OAuth\Connection
   *   The connection to use: this renewal, or what another process stored
   *   meanwhile.
   *
   * @throws \DeltaQa\Cms\Core\Exception\DeltaQaException
   *   When it cannot be renewed.
   */
  private function renewed(Connection $stale): Connection {
    try {
      $renewed = $this->client->refresh($stale);
    }
    catch (OAuthErrorException $refused) {
      if (!$refused->refusesTheConnection()) {
        throw $refused;
      }

      return $this->renewedElsewhere($stale)
        ?? throw new ConnectionLostException('Delta-QA no longer knows the connection of the site', Unlinked::Withdrawn, $refused);
    }
    $stored = self::present($this->store->reload());
    if ($stored->refreshToken !== $stale->refreshToken) {
      // A person connected the site again meanwhile. The connection of before
      // expires without being used.
      return $stored;
    }
    $this->store->save($renewed);

    return $renewed;
  }

  /**
   * Returns what another process stored in place of a connection.
   *
   * @param \DeltaQa\Cms\Core\OAuth\Connection $stale
   *   The connection the server no longer knows.
   *
   * @return \DeltaQa\Cms\Core\OAuth\Connection|null
   *   What replaced it. NULL when nothing came.
   */
  private function renewedElsewhere(Connection $stale): ?Connection {
    $stored = self::present($this->store->reload());
    for ($waited = 0; $stored->refreshToken === $stale->refreshToken; ++$waited) {
      if ($waited === HttpTransportInterface::TIMEOUT_SECONDS) {
        return NULL;
      }
      $this->clock->wait(1);
      $stored = self::present($this->store->reload());
    }

    return $stored;
  }

  /**
   * Whether the access token expires now, or within a minute.
   */
  private function expires(Connection $connection): bool {
    return $connection->expiresBefore($this->clock->now()->modify(self::MARGIN));
  }

  /**
   * Returns the connection of the site, or says it has none.
   */
  private static function present(?Connection $connection): Connection {
    return $connection ?? throw new ConnectionLostException('The site holds no connection to Delta-QA', Unlinked::Withdrawn);
  }

}
