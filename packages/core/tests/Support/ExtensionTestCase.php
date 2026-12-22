<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Tests\Support;

use DeltaQa\Cms\Core\Endpoint;
use DeltaQa\Cms\Core\Exception\DeltaQaException;
use DeltaQa\Cms\Core\Extension;
use PHPUnit\Framework\TestCase;

/**
 * The extension on GoodDeal, talking to a Delta-QA in memory.
 */
abstract class ExtensionTestCase extends TestCase {

  protected const RETURN = 'https://gooddeal.example/wp-admin/admin.php?page=delta-qa';

  protected FixedClock $clock;

  protected DeltaQaInMemory $deltaQa;

  protected GoodDeal $site;

  protected ArrayMemory $memory;

  protected MemoryConnectionStore $connections;

  protected Extension $extension;

  /** @var list<DeltaQaException> what the log of the CMS received */
  protected array $logged = [];

  protected function setUp(): void {
    $this->clock = new FixedClock(new \DateTimeImmutable('2026-12-18T10:00:00Z'));
    $this->deltaQa = new DeltaQaInMemory($this->clock->now(...));
    $this->site = new GoodDeal();
    $this->memory = new ArrayMemory();
    $this->connections = new MemoryConnectionStore();
    $this->extension = $this->extensionOf(Endpoint::saas());
  }

  protected function extensionOf(Endpoint $endpoint): Extension {
    return new Extension(
      $endpoint,
      new DeltaQaTransport($this->deltaQa),
      $this->connections,
      $this->memory,
      $this->site,
      $this->site,
      $this->clock,
      function (DeltaQaException $failure): void {
        $this->logged[] = $failure;
      },
    );
  }

  /**
   * A person connects the site, in the window.
   *
   * @return DeltaQaException|null why the first check could not start
   */
  protected function connect(): ?DeltaQaException {
    $pending = $this->extension->linking->authorize(self::RETURN);

    return $this->extension->linking->connect($pending, $this->deltaQa->agrees($pending->authorizationUrl));
  }

  /**
   * The site is linked and its first check is over, nothing to review: the calls that led there are forgotten.
   */
  protected function connected(): void {
    self::assertNull($this->connect());
    $this->deltaQa->checkFinishes();
    $this->extension->link->readSite();
    $this->deltaQa->calls = [];
    $this->deltaQa->checks = 0;
    $this->memory->writes = [];
  }

  /**
   * What another process of the CMS does — a page of the admin, the deferred task — on the same database: neither
   * sees what the other has read.
   *
   * @param \Closure(): mixed $does
   */
  protected function inAnotherProcess(\Closure $does): void {
    $this->memory->inAnotherProcess(fn () => $this->connections->inAnotherProcess($does));
  }

  protected function raised(\Closure $call): DeltaQaException {
    try {
      $call();
    }
    catch (DeltaQaException $raised) {
      return $raised;
    }
    self::fail('Nothing was raised');
  }

}
