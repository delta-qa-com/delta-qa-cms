<?php

declare(strict_types=1);

namespace Drupal\delta_qa;

use Drupal\Core\State\StateInterface;
use Drupal\delta_qa\CmsCore\Exception\ConnectionLostException;
use Drupal\delta_qa\CmsCore\Link\Unlinked;
use Drupal\delta_qa\CmsCore\OAuth\Connection;
use Drupal\delta_qa\CmsCore\OAuth\ConnectionStoreInterface;
use Drupal\delta_qa\Exception\UnreadableSecretException;

/**
 * The connection of the site, kept sealed in the state of Drupal.
 *
 * The state, not the configuration: a connection belongs to this copy of the
 * site. Its tokens are never shown, never logged.
 */
final class StateConnectionStore implements ConnectionStoreInterface {

  private const KEY = 'delta_qa.connection';

  public function __construct(
    private readonly StateInterface $state,
    private readonly SecretBox $box,
  ) {
  }

  /**
   * {@inheritdoc}
   */
  public function load(): ?Connection {
    $sealed = $this->state->get(self::KEY);
    if ($sealed === NULL) {
      return NULL;
    }
    try {
      return Connection::fromArray($this->box->open($sealed));
    }
    catch (UnreadableSecretException | \InvalidArgumentException $unreadable) {
      throw new ConnectionLostException('The connection kept for this site cannot be read', Unlinked::KeysChanged, $unreadable);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function reload(): ?Connection {
    $this->state->resetCache();
    return $this->load();
  }

  /**
   * {@inheritdoc}
   */
  public function save(#[\SensitiveParameter] Connection $connection): void {
    $this->state->set(self::KEY, $this->box->seal($connection->toArray()));
  }

  /**
   * {@inheritdoc}
   */
  public function forget(): void {
    $this->state->delete(self::KEY);
  }

}
