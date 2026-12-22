<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\OAuth;

/**
 * Where the CMS keeps the connection of its site, sealed.
 *
 * It is an option of WordPress, or the state of Drupal.
 */
interface ConnectionStoreInterface {

  /**
   * Returns the connection of the site.
   *
   * @return \DeltaQa\Cms\Core\OAuth\Connection|null
   *   The connection. NULL when the site is not connected.
   *
   * @throws \DeltaQa\Cms\Core\Exception\ConnectionLostException
   *   When what is kept cannot be read any more: the keys that sealed it
   *   changed.
   */
  public function load(): ?Connection;

  /**
   * Reads the connection past every cache of this process.
   *
   * Another process may have renewed it since.
   *
   * @return \DeltaQa\Cms\Core\OAuth\Connection|null
   *   The connection. NULL when the site is not connected.
   *
   * @throws \DeltaQa\Cms\Core\Exception\ConnectionLostException
   *   When what is kept cannot be read any more.
   */
  public function reload(): ?Connection;

  /**
   * Keeps a connection, in place of the one before.
   */
  public function save(Connection $connection): void;

  /**
   * Forgets the connection.
   */
  public function forget(): void;

}
