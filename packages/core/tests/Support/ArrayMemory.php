<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Tests\Support;

use DeltaQa\Cms\Core\Link\Kept;
use DeltaQa\Cms\Core\Link\MemoryInterface;

/**
 * A memory as a CMS has it: a process reads each value once and keeps it, another one may write it meanwhile.
 */
final class ArrayMemory implements MemoryInterface {

  /** @var array<string, array<array-key, mixed>> what the database holds, whichever process wrote it */
  public array $kept = [];

  /** @var list<Kept> what was written, in order */
  public array $writes = [];

  /** @var (\Closure(): void)|null what another process does just before this one reads again */
  public ?\Closure $beforeRefresh = NULL;

  /** @var array<string, array<array-key, mixed>|null> what this process has read */
  private array $read = [];

  /** @var array<string, array<array-key, mixed>|null> what the other process has read */
  private array $readThere = [];

  public function read(Kept $what): ?array {
    if (!array_key_exists($what->value, $this->read)) {
      $this->read[$what->value] = $this->kept[$what->value] ?? NULL;
    }

    return $this->read[$what->value];
  }

  public function refresh(): void {
    $meanwhile = $this->beforeRefresh;
    $this->beforeRefresh = NULL;
    if ($meanwhile !== NULL) {
      $meanwhile();
    }
    $this->read = [];
  }

  public function write(Kept $what, array $value): void {
    $this->kept[$what->value] = $this->read[$what->value] = $value;
    $this->writes[] = $what;
  }

  public function forget(Kept $what): void {
    unset($this->kept[$what->value]);
    $this->read[$what->value] = NULL;
  }

  /**
   * @param \Closure(): mixed $does what another process does: neither sees what the other has read
   */
  public function inAnotherProcess(\Closure $does): void {
    [$this->read, $this->readThere] = [$this->readThere, $this->read];
    $does();
    [$this->read, $this->readThere] = [$this->readThere, $this->read];
  }

}
