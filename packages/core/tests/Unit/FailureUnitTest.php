<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Tests\Unit;

use DeltaQa\Cms\Core\Exception\AccessNotWithdrawnException;
use DeltaQa\Cms\Core\Exception\ApiException;
use DeltaQa\Cms\Core\Exception\AuthorizationResponseException;
use DeltaQa\Cms\Core\Exception\ConnectionLostException;
use DeltaQa\Cms\Core\Exception\DeltaQaException;
use DeltaQa\Cms\Core\Exception\OAuthErrorException;
use DeltaQa\Cms\Core\Exception\SiteNotLinkedException;
use DeltaQa\Cms\Core\Exception\TransportException;
use DeltaQa\Cms\Core\Exception\UnexpectedResponseException;
use DeltaQa\Cms\Core\Failure\Failure;
use DeltaQa\Cms\Core\Failure\FailureKind;
use DeltaQa\Cms\Core\Link\Unlinked;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * What a failure asks for, and the facts kept of it.
 */
final class FailureUnitTest extends TestCase {

  #[DataProvider('failures')]
  public function testEachFailureSaysWhatItAsksFor(DeltaQaException $failure, FailureKind $kind): void {
    self::assertSame($kind, $failure->kind());
    self::assertSame($kind, Failure::of($failure)->kind);
  }

  /**
   * @return iterable<string, array{DeltaQaException, FailureKind}>
   */
  public static function failures(): iterable {
    yield 'out of reach' => [new TransportException('Timeout'), FailureKind::Passing];
    yield 'a page of a proxy' => [new UnexpectedResponseException('Not JSON', 502), FailureKind::Passing];
    yield 'starting' => [self::api(503, 'SERVER_STARTING'), FailureKind::Passing];
    yield 'a check under way' => [self::api(409, 'SITE_VERIFICATION_BUSY'), FailureKind::Passing];
    yield 'an unknown code of a server in trouble' => [self::api(500, 'SOMETHING_NEW'), FailureKind::Passing];
    yield 'too many calls' => [self::api(429, 'TOO_MANY_REQUESTS'), FailureKind::Passing];
    yield 'a site removed' => [self::api(404, 'SITE_NOT_FOUND'), FailureKind::Unlinked];
    yield 'an access withdrawn' => [new ConnectionLostException('Withdrawn', Unlinked::Withdrawn), FailureKind::Unlinked];
    yield 'a site not linked' => [new SiteNotLinkedException('Never linked'), FailureKind::Unlinked];
    yield 'a role withdrawn' => [self::api(403, 'INSUFFICIENT_ROLE'), FailureKind::AccessRefused];
    yield 'an unknown refusal of the access' => [self::api(403, 'SOMETHING_NEW'), FailureKind::AccessRefused];
    yield 'the limit of the plan' => [self::api(402, 'PLAN_LIMIT_REACHED'), FailureKind::Refused];
    yield 'an unknown refusal' => [self::api(400, 'SOMETHING_NEW'), FailureKind::Refused];
    yield 'a person who refuses' => [new OAuthErrorException('access_denied', NULL), FailureKind::Refused];
    yield 'an authorization server in trouble' => [new OAuthErrorException('server_error', NULL), FailureKind::Passing];
    yield 'an access that could not be withdrawn, out of reach' => [new AccessNotWithdrawnException(new TransportException('Timeout')), FailureKind::Passing];
    yield 'an access that could not be withdrawn, refused' => [new AccessNotWithdrawnException(new OAuthErrorException('invalid_client', NULL)), FailureKind::Refused];
    yield 'a return of another window' => [new AuthorizationResponseException('Another state'), FailureKind::Refused];
  }

  public function testAFailureIsKeptAsFactsThenReadBack(): void {
    $kept = Failure::of(self::api(402, 'PLAN_LIMIT_REACHED'))->toArray();

    self::assertSame(['kind' => 'refused', 'code' => 'PLAN_LIMIT_REACHED', 'ticket' => 'T-1'], $kept);
    self::assertEquals(new Failure(FailureKind::Refused, 'PLAN_LIMIT_REACHED', 'T-1'), Failure::fromArray($kept));
    self::assertEquals(new Failure(FailureKind::Refused, 'invalid_scope'), Failure::of(new OAuthErrorException('invalid_scope', 'Not kept')));
  }

  public function testAFailureAnotherVersionKeptIsNoFailure(): void {
    self::assertNull(Failure::fromArray(['kind' => 'something_new']));
    self::assertNull(Failure::fromArray([]));
  }

  private static function api(int $status, string $code): ApiException {
    return ApiException::of($status, $code, 'Said in a sentence', [], 'T-1', NULL);
  }

}
