<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Tests\Support;

use DeltaQa\Cms\Core\Exception\ConnectionLostException;
use DeltaQa\Cms\Core\Link\Unlinked;
use DeltaQa\Cms\Core\OAuth\Connection;
use DeltaQa\Cms\Core\OAuth\ConnectionStoreInterface;

/**
 * A store as a CMS has it: a process reads the connection once and keeps it, another one may store one meanwhile.
 */
final class MemoryConnectionStore implements ConnectionStoreInterface {

  public int $saves = 0;

  /** Whether the secret keys of the CMS changed since the connection was sealed. */
  public bool $keysChanged = FALSE;

  /** @var array<'saved'|'forgotten', \Closure(): void> what another process does once this one has done so */
  public array $once = [];

  /** @var array{0?: Connection|null} what this process has read; empty when it has read nothing yet */
  private array $read;

  /** @var array{0?: Connection|null} what the other process has read */
  private array $readThere = [];

  /**
   * @param Connection|null $stored what the database holds, whichever process wrote it: this one has read it
   */
  public function __construct(public ?Connection $stored = NULL) {
    $this->read = [$stored];
  }

  public function load(): ?Connection {
    $connection = array_key_exists(0, $this->read) ? $this->read[0] : $this->reload();
    if ($connection !== NULL && $this->keysChanged) {
      throw new ConnectionLostException('Sealed with other keys', Unlinked::KeysChanged);
    }

    return $connection;
  }

  public function reload(): ?Connection {
    $this->read = [$this->stored];

    return $this->load();
  }

  public function save(Connection $connection): void {
    $this->keysChanged = FALSE;
    $this->stored = $connection;
    $this->read = [$connection];
    ++$this->saves;
    $this->isDone('saved');
  }

  public function forget(): void {
    $this->stored = NULL;
    $this->read = [NULL];
    $this->isDone('forgotten');
  }

  /**
   * @param \Closure(): mixed $does what another process does: neither sees what the other has read
   */
  public function inAnotherProcess(\Closure $does): void {
    [$this->read, $this->readThere] = [$this->readThere, $this->read];
    $does();
    [$this->read, $this->readThere] = [$this->readThere, $this->read];
  }

  /**
   * @param 'saved'|'forgotten' $what
   */
  private function isDone(string $what): void {
    $meanwhile = $this->once[$what] ?? NULL;
    unset($this->once[$what]);
    if ($meanwhile !== NULL) {
      $meanwhile();
    }
  }

}
