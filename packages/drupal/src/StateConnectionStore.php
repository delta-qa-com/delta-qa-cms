<?php

declare(strict_types=1);

namespace Drupal\delta_qa;

use Drupal\delta_qa\CmsCore\OAuth\Connection;
use Drupal\delta_qa\CmsCore\OAuth\ConnectionStore;
use Drupal\Core\State\StateInterface;
use Drupal\delta_qa\Exception\UnreadableSecretException;

/**
 * The connection of the site, kept sealed in the state of Drupal.
 *
 * The state, not the configuration: the configuration is exported, put in
 * version control and imported on other copies of the site; a connection
 * belongs to this copy only. Its tokens are never shown, never logged.
 */
final class StateConnectionStore implements ConnectionStore {

  public const KEY = 'delta_qa.connection';

  public function __construct(
    private readonly StateInterface $state,
    private readonly SecretBox $box,
  ) {
  }

  /**
   * {@inheritdoc}
   *
   * @throws \Drupal\delta_qa\Exception\UnreadableSecretException
   *   When the stored connection was sealed with another hash_salt.
   */
  public function load(): ?Connection {
    $sealed = $this->state->get(self::KEY);
    if ($sealed === NULL) {
      return NULL;
    }
    if (!is_string($sealed)) {
      throw new UnreadableSecretException('The stored connection is not a sealed value');
    }
    $stored = json_decode($this->box->open($sealed), TRUE, 4, JSON_THROW_ON_ERROR);
    if (!is_array($stored)) {
      throw new UnreadableSecretException('The stored connection is not a connection');
    }
    return Connection::fromArray($stored);
  }

  /**
   * {@inheritdoc}
   */
  public function save(Connection $connection): void {
    $this->state->set(self::KEY, $this->box->seal(json_encode($connection->toArray(), JSON_THROW_ON_ERROR)));
  }

  /**
   * Forgets the connection.
   */
  public function forget(): void {
    $this->state->delete(self::KEY);
  }

}
