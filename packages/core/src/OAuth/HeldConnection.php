<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\OAuth;

/**
 * A connection held by this process only.
 *
 * It is the one a person has just given, before the CMS keeps it.
 */
final class HeldConnection implements ConnectionStoreInterface {

  public function __construct(#[\SensitiveParameter] private Connection $connection) {
  }

  /**
   * {@inheritdoc}
   */
  public function load(): Connection {
    return $this->connection;
  }

  /**
   * {@inheritdoc}
   */
  public function reload(): Connection {
    return $this->connection;
  }

  /**
   * {@inheritdoc}
   */
  public function save(#[\SensitiveParameter] Connection $connection): void {
    $this->connection = $connection;
  }

  /**
   * {@inheritdoc}
   */
  public function forget(): void {
    throw new \LogicException('A connection held by this process leaves with it');
  }

}
