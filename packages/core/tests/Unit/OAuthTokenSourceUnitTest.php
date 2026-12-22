<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Tests\Unit;

use DeltaQa\Cms\Core\Endpoint;
use DeltaQa\Cms\Core\Exception\ConnectionLostException;
use DeltaQa\Cms\Core\Exception\DeltaQaException;
use DeltaQa\Cms\Core\Exception\OAuthErrorException;
use DeltaQa\Cms\Core\Exception\TransportException;
use DeltaQa\Cms\Core\Failure\FailureKind;
use DeltaQa\Cms\Core\Link\Unlinked;
use DeltaQa\Cms\Core\OAuth\Connection;
use DeltaQa\Cms\Core\OAuth\OAuthClient;
use DeltaQa\Cms\Core\OAuth\OAuthTokenSource;
use DeltaQa\Cms\Core\Tests\Support\FakeTransport;
use DeltaQa\Cms\Core\Tests\Support\FixedClock;
use DeltaQa\Cms\Core\Tests\Support\MemoryConnectionStore;
use PHPUnit\Framework\TestCase;

/**
 * The token of the site, renewed by several processes of the CMS at once: none takes the renewal of another one for a
 * lost connection.
 */
final class OAuthTokenSourceUnitTest extends TestCase {

  private const VALID = '2026-12-18T10:05:00Z';

  private const EXPIRING = '2026-12-18T10:00:59Z';

  private FakeTransport $transport;

  private FixedClock $clock;

  protected function setUp(): void {
    $this->transport = new FakeTransport();
    $this->clock = new FixedClock(new \DateTimeImmutable('2026-12-18T10:00:00Z'));
  }

  public function testASiteWithoutConnectionHasLostIt(): void {
    $lost = $this->raised(fn () => $this->source(new MemoryConnectionStore())->accessToken());

    self::assertInstanceOf(ConnectionLostException::class, $lost);
    self::assertSame(Unlinked::Withdrawn, $lost->reason);
    self::assertSame(FailureKind::Unlinked, $lost->kind());
  }

  public function testAValidTokenIsGivenAsItIs(): void {
    $store = new MemoryConnectionStore(self::connection(1, self::VALID));

    self::assertSame('access-1', $this->source($store)->accessToken());
    self::assertSame([], $this->transport->requests);
    self::assertSame(0, $store->saves);
  }

  public function testATokenExpiringWithinAMinuteIsRenewedAndTheRenewalStored(): void {
    $store = new MemoryConnectionStore(self::connection(1, self::EXPIRING));
    $this->answerRenewal();

    self::assertSame('access-2', $this->source($store)->accessToken());
    self::assertSame(1, $store->saves);
    self::assertSame('refresh-2', $store->stored?->refreshToken);
  }

  public function testAConnectionAnotherProcessHasRenewedIsTakenWithoutAsking(): void {
    $store = new MemoryConnectionStore(self::connection(1, self::EXPIRING));
    $store->stored = self::connection(2, self::VALID);

    self::assertSame('access-2', $this->source($store)->accessToken());
    self::assertSame([], $this->transport->requests);
    self::assertSame(0, $store->saves);
  }

  public function testAConnectionThisProcessBelievesAbsentIsReadAgain(): void {
    $store = new MemoryConnectionStore();
    $store->stored = self::connection(2, self::VALID);

    self::assertSame('access-2', $this->source($store)->accessToken());
    self::assertSame([], $this->transport->requests);
  }

  public function testAConnectionGivenWhileThisOneIsRenewedIsKeptAndTaken(): void {
    $store = new MemoryConnectionStore(self::connection(1, self::EXPIRING));
    $this->answerRenewal();
    $this->transport->meanwhile = static function () use ($store): void {
      $store->stored = self::connection(7, self::VALID);
    };

    self::assertSame('access-7', $this->source($store)->accessToken());
    self::assertSame('refresh-7', $store->stored?->refreshToken);
    self::assertSame(0, $store->saves);
  }

  public function testAConnectionTakenAwayWhileItIsRenewedDoesNotComeBack(): void {
    $store = new MemoryConnectionStore(self::connection(1, self::EXPIRING));
    $this->answerRenewal();
    $this->transport->meanwhile = static function () use ($store): void {
      $store->stored = NULL;
    };

    self::assertInstanceOf(ConnectionLostException::class, $this->raised(fn () => $this->source($store)->accessToken()));
    self::assertNull($store->stored);
  }

  public function testARenewalLostAgainstAnotherProcessWaitsForTheConnectionItStores(): void {
    $store = new MemoryConnectionStore(self::connection(1, self::EXPIRING));
    $this->answerRefusedRenewal('invalid_grant');
    // The other process waits for its answer as long as a call may last.
    $this->clock->meanwhile = function () use ($store): void {
      if ($this->clock->waited === 20) {
        $store->stored = self::connection(2, self::VALID);
      }
    };

    self::assertSame('access-2', $this->source($store)->accessToken());
    self::assertSame(20, $this->clock->waited);
    self::assertSame(0, $store->saves);
  }

  public function testARefusedRenewalNoOtherProcessMadeIsALostConnection(): void {
    $store = new MemoryConnectionStore(self::connection(1, self::EXPIRING));
    $this->answerRefusedRenewal('invalid_grant');

    $lost = $this->raised(fn () => $this->source($store)->accessToken());

    self::assertInstanceOf(ConnectionLostException::class, $lost);
    self::assertSame(Unlinked::Withdrawn, $lost->reason);
    self::assertInstanceOf(OAuthErrorException::class, $lost->getPrevious());
    self::assertSame(20, $this->clock->waited);
    self::assertStringNotContainsString('refresh-1', (string) $lost);
  }

  public function testAnAuthorizationServerInTroubleDoesNotLoseTheConnection(): void {
    $store = new MemoryConnectionStore(self::connection(1, self::EXPIRING));
    $this->answerRefusedRenewal('temporarily_unavailable');

    $failure = $this->raised(fn () => $this->source($store)->accessToken());

    self::assertInstanceOf(OAuthErrorException::class, $failure);
    self::assertSame(FailureKind::Passing, $failure->kind());
    self::assertSame(0, $this->clock->waited);
  }

  public function testAnAuthorizationServerOutOfReachDoesNotLoseTheConnection(): void {
    $store = new MemoryConnectionStore(self::connection(1, self::EXPIRING));
    $this->transport->fail(new TransportException('Connection refused'));

    self::assertSame(FailureKind::Passing, $this->raised(fn () => $this->source($store)->accessToken())->kind());
    self::assertNotNull($store->stored);
  }

  public function testATokenRefusedBeforeItsTimeIsRenewed(): void {
    $store = new MemoryConnectionStore(self::connection(1, self::VALID));
    $this->answerRenewal();
    $source = $this->source($store);

    self::assertTrue($source->renew('access-1'));
    self::assertSame('access-2', $source->accessToken());
  }

  public function testATokenRefusedAfterAnotherProcessRenewedItIsNotRenewedAgain(): void {
    $store = new MemoryConnectionStore(self::connection(1, self::VALID));
    $store->stored = self::connection(2, self::VALID);
    $source = $this->source($store);

    self::assertTrue($source->renew('access-1'));
    self::assertSame('access-2', $source->accessToken());
    self::assertSame([], $this->transport->requests);
  }

  private function source(MemoryConnectionStore $store): OAuthTokenSource {
    return new OAuthTokenSource($store, new OAuthClient(Endpoint::saas(), $this->transport, $this->clock), $this->clock);
  }

  private function answerRenewal(): void {
    $this->describe()->answer(200, ['access_token' => 'access-2', 'token_type' => 'Bearer', 'expires_in' => 3600, 'refresh_token' => 'refresh-2']);
  }

  private function answerRefusedRenewal(string $error): void {
    $this->describe()->answer(400, ['error' => $error]);
  }

  private function describe(): FakeTransport {
    return $this->transport->answer(200, [
      'issuer' => 'https://app.delta-qa.com',
      'authorization_endpoint' => 'https://app.delta-qa.com/api/oauth/authorize',
      'token_endpoint' => 'https://app.delta-qa.com/api/oauth/token',
      'registration_endpoint' => 'https://app.delta-qa.com/api/oauth/register',
      'code_challenge_methods_supported' => ['S256'],
    ]);
  }

  private static function connection(int $n, string $expiresAt): Connection {
    return new Connection('client-1', 'access-' . $n, 'refresh-' . $n, new \DateTimeImmutable($expiresAt));
  }

  private function raised(\Closure $call): DeltaQaException {
    try {
      $call();
    }
    catch (DeltaQaException $raised) {
      return $raised;
    }
    self::fail('Nothing was raised');
  }

}
