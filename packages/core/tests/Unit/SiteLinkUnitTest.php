<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Tests\Unit;

use DeltaQa\Cms\Core\Endpoint;
use DeltaQa\Cms\Core\Exception\ConnectionLostException;
use DeltaQa\Cms\Core\Exception\DeltaQaException;
use DeltaQa\Cms\Core\Exception\InsufficientRoleException;
use DeltaQa\Cms\Core\Exception\SiteNotFoundException;
use DeltaQa\Cms\Core\Exception\SiteNotLinkedException;
use DeltaQa\Cms\Core\Exception\TransportException;
use DeltaQa\Cms\Core\Exception\ValidationErrorException;
use DeltaQa\Cms\Core\Link\CheckStatus;
use DeltaQa\Cms\Core\Link\FailedCheck;
use DeltaQa\Cms\Core\Link\Kept;
use DeltaQa\Cms\Core\Link\LaunchedCheck;
use DeltaQa\Cms\Core\Link\SiteLink;
use DeltaQa\Cms\Core\Link\Unlinked;
use DeltaQa\Cms\Core\Model\AutoVerify;
use DeltaQa\Cms\Core\Model\UpdateKind;
use DeltaQa\Cms\Core\Tests\Support\ExtensionTestCase;
use DeltaQa\Cms\Core\Tests\Support\GoodDeal;
use DeltaQa\Cms\Core\Updates\Software;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The link once it is made: what it says of the site, and how it ends.
 */
final class SiteLinkUnitTest extends ExtensionTestCase {

  public function testASiteNeverLinkedAsksNothingOfDeltaQa(): void {
    self::assertNull($this->link()->linked());
    self::assertNull($this->link()->unlinked());
    self::assertNull($this->link()->judgement());
    self::assertInstanceOf(SiteNotLinkedException::class, $this->raised(fn () => $this->link()->readSite()));
    $this->link()->declareIfChanged();
    $this->link()->disconnect();

    self::assertSame([], $this->deltaQa->calls);
  }

  // The state of the last check.

  public function testACheckLaunchedFromHereIsUnderWayUntilItsResult(): void {
    $this->connected();
    self::assertSame(CheckStatus::NothingToReview, $this->checkStatus());

    $this->link()->verifyNow();
    self::assertSame(CheckStatus::UnderWay, $this->checkStatus());

    $this->deltaQa->checkFinishes(3);
    self::assertSame(CheckStatus::ToReview, $this->checkStatus());

    $this->deltaQa->everyPageIsJudged();
    self::assertSame(CheckStatus::NothingToReview, $this->checkStatus());
  }

  public function testACheckThatFailsAfterOneThatSucceededIsSaid(): void {
    $this->connected();

    $this->link()->verifyNow();
    $this->deltaQa->checkFails('SCAN_NAVIGATION_TIMEOUT');

    self::assertSame(CheckStatus::Failed, $this->checkStatus());
  }

  public function testASecondFailureInARowEndsTheCheckLaunched(): void {
    $this->connected();
    $this->deltaQa->checkFails('SCAN_NAVIGATION_TIMEOUT');

    $this->link()->verifyNow();
    self::assertSame(CheckStatus::UnderWay, $this->checkStatus());

    $this->deltaQa->checkFails('SCAN_NAVIGATION_TIMEOUT');
    self::assertSame(CheckStatus::Failed, $this->checkStatus());
  }

  public function testACheckWithoutResultAfterTwoHoursIsNoLongerAwaited(): void {
    $this->connected();
    $this->link()->verifyNow();

    $this->clock->pass(LaunchedCheck::AWAITED_SECONDS);

    self::assertSame(CheckStatus::NothingToReview, $this->checkStatus());
  }

  public function testACheckIsNoLongerAwaitedOnceTheClockIsPutBack(): void {
    $this->connected();
    $this->clock->pass(30 * 86400);
    $this->link()->verifyNow();

    $this->clock->pass(-3600);
    self::assertSame(CheckStatus::UnderWay, $this->checkStatus());
    $this->clock->pass(-29 * 86400);

    self::assertSame(CheckStatus::NothingToReview, $this->checkStatus());
  }

  public function testACheckDeltaQaRefusesIsNotUnderWay(): void {
    $this->connected();
    $this->deltaQa->refuse('POST verifications', 409, 'SITE_NOT_ACTIVE');

    $this->raised(fn () => $this->link()->verifyNow());

    self::assertSame(CheckStatus::NothingToReview, $this->checkStatus());
  }

  // What waits for a judgement.

  public function testTheLastCheckIsKeptWhileItWaitsForAJudgement(): void {
    $this->connected();
    $this->site->moves('woocommerce/woocommerce.php', '9.5');
    $this->site->moves('yoast/yoast.php', '24.1');
    $this->extension->updates->report();
    $this->deltaQa->checkFinishes(2);
    $this->link()->readSite();

    $judgement = $this->link()->judgement();
    self::assertNotNull($judgement);
    self::assertSame(2, $judgement->pages);
    self::assertSame(['WooCommerce 9.5', 'Yoast SEO 24.1'], $judgement->names);
    self::assertFalse($judgement->more);
    self::assertStringStartsWith('https://app.delta-qa.com/comparisons/', $judgement->url);

    $this->deltaQa->everyPageIsJudged();
    $this->link()->readSite();
    self::assertNull($this->link()->judgement());
  }

  public function testEveryUpdateSinceTheLastJudgementIsNamed(): void {
    $this->connected();
    // Each check compares the pages with those last approved: what the first update changed, the second one shows.
    $this->isUpdated('woocommerce/woocommerce.php', '9.5');
    $this->isUpdated('yoast/yoast.php', '24.1');
    self::assertSame(['WooCommerce 9.5', 'Yoast SEO 24.1'], $this->link()->judgement()?->names);

    $this->isUpdated('woocommerce/woocommerce.php', '9.6');
    self::assertSame(['WooCommerce 9.6', 'Yoast SEO 24.1'], $this->link()->judgement()?->names);

    $this->deltaQa->everyPageIsJudged();
    $this->isUpdated('storefront', '4.7');
    self::assertSame(['Storefront 4.7'], $this->link()->judgement()?->names);
  }

  public function testACheckAskedByAPersonKeepsTheNamesOfTheUpdatesBefore(): void {
    $this->connected();
    $this->isUpdated('woocommerce/woocommerce.php', '9.5');

    $this->link()->verifyNow();
    $this->deltaQa->checkFinishes(3);
    $this->link()->readSite();

    self::assertSame(['WooCommerce 9.5'], $this->link()->judgement()?->names);
    self::assertSame(3, $this->link()->judgement()->pages);
  }

  public function testAtMostFiveUpdatesAreNamedTheFirstOnes(): void {
    $this->connected();
    foreach (range(1, 6) as $n) {
      $this->site->install(new Software(UpdateKind::Extension, 'plugin-' . $n, 'Plugin ' . $n, '1.0'));
    }
    $this->extension->updates->report();
    foreach (range(1, 6) as $n) {
      $this->site->moves('plugin-' . $n, '1.1');
    }
    $this->isUpdated('woocommerce/woocommerce.php', '9.5');

    $judgement = $this->link()->judgement();
    self::assertSame(['WooCommerce 9.5', 'Plugin 1 1.1', 'Plugin 2 1.1', 'Plugin 3 1.1', 'Plugin 4 1.1'], $judgement?->names);
    self::assertTrue($judgement->more);

    // The one that no longer fits does not take the place of another, one named already changes its version.
    $this->isUpdated('yoast/yoast.php', '24.1');
    $this->isUpdated('plugin-1', '1.2');
    $judgement = $this->link()->judgement();
    self::assertSame(['WooCommerce 9.5', 'Plugin 1 1.2', 'Plugin 2 1.1', 'Plugin 3 1.1', 'Plugin 4 1.1'], $judgement?->names);
    self::assertTrue($judgement->more);
  }

  /**
   * @param list<string> $names
   */
  #[DataProvider('launches')]
  public function testAnUpdateIsNamedByItsNewVersion(string $launch, array $names): void {
    $this->connected();
    $this->deltaQa->checkFinishes(1, [$launch]);

    $this->link()->readSite();

    self::assertSame($names, $this->link()->judgement()?->names);
  }

  /**
   * @return iterable<string, array{string, list<string>}>
   */
  public static function launches(): iterable {
    yield 'one' => ['WooCommerce 9.4 → 9.5', ['WooCommerce 9.5']];
    yield 'a comma in a name' => ['Forms 1 → 2, Blocks, Maps & Sliders 3.0 → 3.1, WordPress 7.1 → 7.2', ['Forms 2', 'Blocks, Maps & Sliders 3.1', 'WordPress 7.2']];
    yield 'a space in a version' => ['Forms 1.9 → 2.0 beta 1, WordPress 7.1 → 7.2', ['Forms 2.0 beta 1', 'WordPress 7.2']];
    yield 'an arrow in a name' => ['Old → New 1 → 2', ['Old → New 2']];
    yield 'a name made of digits' => ['2048 1 → 2', ['2048 2']];
    yield 'words Delta-QA may write one day' => ['Launched from Delta-QA', ['Launched from Delta-QA']];
  }

  // A check that could not finish.

  public function testACheckThatCouldNotFinishIsKeptUntilAnotherOneIsLaunched(): void {
    $this->connected();
    $this->site->moves('woocommerce/woocommerce.php', '9.5');
    $this->extension->updates->report();
    self::assertNull($this->failedCheck());

    $this->deltaQa->checkFails('SCAN_NETWORK_ERROR');
    $this->link()->readSite();
    self::assertSame('SCAN_NETWORK_ERROR', $this->failedCheck()?->code);
    self::assertStringStartsWith('T-', (string) $this->failedCheck()?->ticket);

    $this->link()->verifyNow();
    self::assertNull($this->failedCheck());
    $this->link()->readSite();
    self::assertNull($this->failedCheck());

    $this->deltaQa->checkFails('SCAN_NAVIGATION_TIMEOUT');
    $this->link()->readSite();
    self::assertSame('SCAN_NAVIGATION_TIMEOUT', $this->failedCheck()?->code);
  }

  public function testACheckThatFinishesAfterwardsEndsTheAlarm(): void {
    $this->connected();
    $this->deltaQa->checkFails('SCAN_NETWORK_ERROR');
    $this->link()->readSite();

    $this->deltaQa->checkIsLaunchedThere();
    $this->deltaQa->checkFinishes();
    $this->link()->readSite();

    self::assertNull($this->failedCheck());
  }

  public function testChecksThatFailInARowShareTheLastOneThatFinished(): void {
    $this->connected();
    $fails = function (): ?string {
      $this->link()->verifyNow();
      $this->deltaQa->checkFails('SCAN_NAVIGATION_TIMEOUT');
      $this->link()->readSite();

      return $this->failedCheck()?->after;
    };
    $first = $fails();
    self::assertNotNull($first);
    self::assertSame($first, $fails());

    $this->deltaQa->checkFinishes();

    self::assertNotContains($fails(), [$first, NULL]);
  }

  public function testTheFirstCheckOfASiteThatFailsFollowsNone(): void {
    $this->connect();
    $this->deltaQa->checkFails('SCAN_BOT_DETECTED');
    $this->link()->readSite();

    self::assertSame(['SCAN_BOT_DETECTED', NULL], [$this->failedCheck()?->code, $this->failedCheck()?->after]);
  }

  public function testACancelledCheckIsNoAlarm(): void {
    $this->connected();
    $this->deltaQa->checkFails(NULL);

    self::assertSame(CheckStatus::Failed, $this->checkStatus());
    self::assertNull($this->failedCheck());
  }

  public function testAStateReadAgainTheSameIsNotWrittenAgain(): void {
    $this->connected();
    $this->deltaQa->checkFinishes(1);
    $this->link()->readSite();
    $this->memory->writes = [];

    $this->link()->readSite();

    self::assertSame([], $this->memory->writes);
  }

  // A copy of the site.

  #[DataProvider('sameSite')]
  public function testTheSameSiteStaysLinked(?string $address): void {
    $this->connected();
    $this->site->address = $address;

    self::assertNotNull($this->link()->linked());
    self::assertNull($this->link()->unlinked());
    self::assertNull($this->link()->elsewhere());
  }

  /**
   * @return iterable<string, array{string|null}>
   */
  public static function sameSite(): iterable {
    yield 'as it was linked' => ['https://gooddeal.example'];
    yield 'another scheme' => ['http://gooddeal.example'];
    yield 'with www' => ['https://www.gooddeal.example/'];
    yield 'in capitals' => ['https://GoodDeal.example'];
    yield 'a command line, that has no address' => [NULL];
  }

  #[DataProvider('copies')]
  public function testACopyOfTheSiteIsNotLinkedAndAsksNothingInTheNameOfTheOriginal(string $address): void {
    $this->connected();
    $this->deltaQa->checkFinishes(1);
    $this->deltaQa->checkFails('SCAN_NETWORK_ERROR');
    $this->link()->readSite();
    self::assertNotNull($this->link()->judgement());
    self::assertNotNull($this->link()->failedCheck());
    $kept = $this->memory->kept;
    $this->deltaQa->calls = [];
    $this->site->address = $address;
    $this->site->moves('woocommerce/woocommerce.php', '9.5');

    self::assertNull($this->link()->linked());
    self::assertSame(Unlinked::AddressChanged, $this->link()->unlinked());
    self::assertSame('https://gooddeal.example/', $this->link()->elsewhere()?->url);
    self::assertNull($this->link()->judgement());
    self::assertNull($this->link()->failedCheck());
    self::assertInstanceOf(SiteNotLinkedException::class, $this->raised(fn () => $this->link()->readSite()));
    self::assertInstanceOf(SiteNotLinkedException::class, $this->raised(fn () => $this->extension->updates->checkNow()));
    self::assertNull($this->extension->updates->report());
    $this->link()->declareIfChanged();
    self::assertSame($kept, $this->memory->kept);

    self::assertSame(Unlinked::AddressChanged, $this->link()->disconnect());
    self::assertSame([], $this->deltaQa->calls);
    self::assertCount(1, $this->deltaQa->grants);
    self::assertSame([], $this->memory->kept);
    self::assertNull($this->connections->stored);
  }

  /**
   * @return iterable<string, array{string}>
   */
  public static function copies(): iterable {
    yield 'a staging' => ['https://staging.gooddeal.example'];
    yield 'a folder of the same host' => ['https://gooddeal.example/staging'];
    yield 'another port' => ['http://gooddeal.example:8080'];
    yield 'a laptop' => ['http://localhost'];
  }

  /**
   * A version of the extension that keeps another link reads none, instead of a part of it.
   */
  #[DataProvider('partsOfTheLink')]
  public function testALinkAnotherVersionKeptIsNoLink(string $part): void {
    $this->connected();
    unset($this->memory->kept[Kept::Site->value][$part]);
    $this->memory->refresh();

    self::assertNull($this->link()->linked());
    self::assertNull($this->link()->unlinked());
  }

  /**
   * @return iterable<string, array{string}>
   */
  public static function partsOfTheLink(): iterable {
    foreach (['id', 'url', 'client', 'linkedAt', 'deltaQa'] as $part) {
      yield $part => [$part];
    }
  }

  public function testASiteLinkedToAnotherDeltaQaIsNotLinkedToThisOne(): void {
    $this->connected();

    $elsewhere = $this->extensionOf(Endpoint::forApp('https://delta-qa.gooddeal.example'))->link;

    self::assertNull($elsewhere->linked());
    self::assertNull($elsewhere->unlinked());
  }

  // A link that ends.

  public function testASiteRemovedAtDeltaQaIsForgottenAndItsAccessWithdrawn(): void {
    $this->connected();
    $this->deltaQa->checkFinishes(1);
    $this->deltaQa->checkFails('SCAN_NETWORK_ERROR');
    $this->link()->readSite();
    $this->deltaQa->removeSite();

    self::assertInstanceOf(SiteNotFoundException::class, $this->raised(fn () => $this->link()->readSite()));

    self::assertSame(Unlinked::Removed, $this->link()->unlinked());
    self::assertNull($this->link()->linked());
    self::assertNull($this->link()->judgement());
    self::assertNull($this->connections->stored);
    self::assertSame([], $this->deltaQa->grants);
    self::assertEqualsCanonicalizing([Kept::Told->value, Kept::Unlinked->value], array_keys($this->memory->kept));
    self::assertCount(1, $this->logged);
  }

  public function testWhatWaitedForAnAnswerLeavesWithTheLink(): void {
    $this->connected();
    $this->link()->verifyNow();
    $this->deltaQa->refuse('POST updates', 402, 'PLAN_LIMIT_REACHED');
    $this->site->moves('woocommerce/woocommerce.php', '9.5');
    $this->extension->updates->report();
    $this->deltaQa->cut('POST updates');
    $this->site->moves('yoast/yoast.php', '24.1');
    $this->extension->updates->report();
    self::assertSame(CheckStatus::UnderWay, $this->checkStatus());
    self::assertNotNull($this->extension->updates->refused());
    self::assertNotNull($this->extension->updates->waiting());
    $this->deltaQa->removeSite();

    $this->link()->refresh();

    self::assertEqualsCanonicalizing([Kept::Told->value, Kept::Unlinked->value], array_keys($this->memory->kept));
  }

  public function testAnAccessWithdrawnAtDeltaQaAsksToConnectAgain(): void {
    $this->connected();
    $this->deltaQa->withdrawAccess();

    $lost = $this->raised(fn () => $this->link()->readSite());

    self::assertInstanceOf(ConnectionLostException::class, $lost);
    self::assertSame(Unlinked::Withdrawn, $this->link()->unlinked());
    self::assertNull($this->connections->stored);
    self::assertSame([$lost], $this->logged);
    self::assertNotContains('revoke', $this->deltaQa->calls, 'Nothing is left to withdraw');
  }

  public function testEachLossOfTheLinkHasItsMark(): void {
    $this->connected();
    $isLost = function (): ?string {
      $this->deltaQa->removeSite();
      $this->link()->refresh();

      return $this->link()->unlinkedMark();
    };
    self::assertNull($this->link()->unlinkedMark());
    $first = $isLost();
    self::assertNotNull($first);

    $this->clock->pass(86400);
    self::assertSame($first, $this->link()->unlinkedMark());
    $this->connect();
    self::assertNull($this->link()->unlinkedMark());

    self::assertNotContains($isLost(), [$first, NULL]);
  }

  public function testEachCopyOfTheSiteHasItsMark(): void {
    $this->connected();
    $at = function (string $address): ?string {
      $this->site->address = $address;

      return $this->link()->unlinkedMark();
    };
    $staging = $at('https://staging.gooddeal.example');
    self::assertNotNull($staging);
    self::assertSame($staging, $at('http://www.staging.gooddeal.example/'), 'It is the same copy');

    self::assertNotContains($at('https://gooddeal-outlet.example'), [$staging, NULL]);
    self::assertNull($at('https://gooddeal.example'));

    // Removed there, then connected anew: another site, of which this is a copy again.
    $this->deltaQa->removeSite();
    $this->connected();
    self::assertNotContains($at('https://staging.gooddeal.example'), [$staging, NULL]);
  }

  public function testKeysOfTheCmsThatChangedAskToConnectAgain(): void {
    $this->connected();
    $this->connections->keysChanged = TRUE;

    self::assertInstanceOf(ConnectionLostException::class, $this->raised(fn () => $this->link()->readSite()));

    self::assertSame(Unlinked::KeysChanged, $this->link()->unlinked());
    self::assertNull($this->connections->stored);
  }

  public function testASiteCanBeConnectedAgainWhateverTheKeysOfTheCms(): void {
    $this->connected();
    $this->connections->keysChanged = TRUE;

    self::assertNull($this->connect());

    self::assertSame(CheckStatus::NothingToReview, $this->checkStatus());
  }

  public function testARefusedAccessForgetsNothing(): void {
    $this->connected();
    $kept = $this->memory->kept;
    $this->deltaQa->refuse('GET site', 403, 'INSUFFICIENT_ROLE');

    self::assertInstanceOf(InsufficientRoleException::class, $this->raised(fn () => $this->link()->readSite()));

    self::assertSame($kept, $this->memory->kept);
    self::assertNotNull($this->connections->stored);
    self::assertNotNull($this->link()->linked());
  }

  public function testDeltaQaOutOfReachForgetsNothing(): void {
    $this->connected();
    $this->deltaQa->cut('GET site');

    self::assertInstanceOf(TransportException::class, $this->raised(fn () => $this->link()->readSite()));

    self::assertNotNull($this->link()->linked());
  }

  public function testADeletedExtensionWithdrawsItsAccessAndForgetsEverything(): void {
    $this->connected();
    $this->link()->verifyNow();

    self::assertNull($this->link()->disconnect());

    self::assertSame([], $this->deltaQa->grants);
    self::assertSame([], $this->memory->kept);
    self::assertNull($this->connections->stored);
    self::assertNull($this->link()->unlinked());
    self::assertNull($this->link()->disconnect());
  }

  public function testAnAccessTheKeysOfTheCmsNoLongerOpenIsLeftAndSaid(): void {
    $this->connected();
    $this->connections->keysChanged = TRUE;

    self::assertSame(Unlinked::KeysChanged, $this->link()->disconnect());

    self::assertCount(1, $this->deltaQa->grants);
    self::assertSame([], $this->memory->kept);
    self::assertNull($this->connections->stored);
  }

  public function testAnAccessThatCannotBeWithdrawnIsWrittenInTheLogAndEverythingForgotten(): void {
    $this->connected();
    $this->deltaQa->cut('revoke');

    $this->link()->disconnect();

    self::assertSame(['The access this site no longer uses could not be withdrawn: withdraw it in Delta-QA'], array_map(static fn (DeltaQaException $said): string => $said->getMessage(), $this->logged));
    self::assertInstanceOf(TransportException::class, $this->logged[0]->getPrevious());
    self::assertSame([], $this->memory->kept);
    self::assertNull($this->connections->stored);
  }

  // Two processes of the CMS: a call made on a link another one changes meanwhile.

  public function testACallThatWaitedOnTheLinkOfBeforeIsMadeOnTheOneOfNow(): void {
    $this->connected();
    $this->deltaQa->withdrawAccess();
    $this->clock->meanwhile = fn () => $this->clock->waited === 3 ? $this->isConnectedElsewhereTo('Another workspace') : NULL;

    $site = $this->link()->readSite();

    self::assertSame(3, $this->clock->waited);
    self::assertSame($this->deltaQa->siteId, $site->id);
    $this->assertLinkedToTheSiteOfNow();
  }

  public function testACallOnASiteRemovedSinceIsMadeOnTheOneConnectedAfterIt(): void {
    $this->connected();
    $this->deltaQa->removeSite();
    // Delta-QA could not be told that the connection of before is no longer used.
    $this->deltaQa->cut('revoke');
    $this->isConnectedElsewhereTo('Another workspace');
    $this->logged = [];

    $site = $this->link()->readSite();

    self::assertSame($this->deltaQa->siteId, $site->id);
    $this->assertLinkedToTheSiteOfNow();
  }

  public function testTheSameSiteConnectedAgainMeanwhileIsAnotherLink(): void {
    $this->connected();
    $same = $this->deltaQa->siteId;
    $this->deltaQa->withdrawAccess();
    $this->memory->beforeRefresh = fn () => $this->isConnectedElsewhereTo($this->deltaQa->workspace);

    self::assertSame($same, $this->link()->readSite()->id);

    $this->assertLinkedToTheSiteOfNow();
  }

  public function testALinkBeingMadeIsNotForgottenByACallOnTheOneOfBefore(): void {
    $this->connected();
    $this->connections->once['saved'] = $this->anotherProcessThatReadTheSiteAsksForItsState();
    $this->deltaQa->workspace = 'Another workspace';

    $this->connect();

    $this->assertLinkedToTheSiteOfNow();
  }

  public function testALinkBeingLostIsLostOnce(): void {
    $this->connected();
    $this->deltaQa->removeSite();
    $this->connections->once['forgotten'] = $this->anotherProcessThatReadTheSiteAsksForItsState();

    $this->link()->refresh();

    self::assertSame(Unlinked::Removed, $this->link()->unlinked());
    self::assertCount(1, $this->logged);
  }

  public function testALinkBeingWithdrawnIsNotLost(): void {
    $this->connected();
    $this->connections->once['forgotten'] = $this->anotherProcessThatReadTheSiteAsksForItsState();

    self::assertNull($this->link()->disconnect());

    self::assertSame([], $this->memory->kept);
    self::assertSame([], $this->logged);
  }

  public function testALinkAnotherProcessFoundLostKeepsItsReasonAndItsMoment(): void {
    $this->connected();
    $this->deltaQa->removeSite();
    $this->inAnotherProcess(fn () => $this->link()->refresh());
    $lost = $this->memory->kept[Kept::Unlinked->value];
    $this->clock->pass(5);

    self::assertInstanceOf(ConnectionLostException::class, $this->raised(fn () => $this->link()->readSite()));

    self::assertSame(Unlinked::Removed, $this->link()->unlinked());
    self::assertSame($lost, $this->memory->kept[Kept::Unlinked->value]);
    self::assertCount(1, $this->logged);
  }

  public function testAnExtensionDeletedWhileACallWaitsLeavesNothing(): void {
    $this->connected();
    $this->deltaQa->withdrawAccess();
    $this->clock->meanwhile = fn () => $this->inAnotherProcess(function (): void {
      $this->link()->disconnect();
    });

    $this->raised(fn () => $this->link()->readSite());

    self::assertSame([], $this->memory->kept);
    self::assertNull($this->connections->stored);
    self::assertSame([], $this->logged);
  }

  // What the site declares.

  public function testTheSiteIsDeclaredAgainOnlyWhenItChanged(): void {
    $this->connected();
    $this->link()->declareIfChanged();
    self::assertSame([], $this->deltaQa->calls);

    $this->site->name = 'GoodDeal Outlet';
    $this->link()->declareIfChanged();
    $this->link()->declareIfChanged();

    self::assertSame(['PUT site'], $this->deltaQa->calls);
    self::assertSame('GoodDeal Outlet', $this->deltaQa->declared['name']);
  }

  public function testADeclarationThatCouldNotBeSentIsSentAgain(): void {
    $this->connected();
    $this->site->name = 'GoodDeal Outlet';
    $this->deltaQa->cut('PUT site');
    $this->link()->declareIfChanged();
    self::assertInstanceOf(TransportException::class, $this->logged[0] ?? NULL);

    $this->deltaQa->accept('PUT site');
    $this->link()->declareIfChanged();

    self::assertSame('GoodDeal Outlet', $this->deltaQa->declared['name']);
  }

  public function testADeclarationDeltaQaRefusesIsNotSentAgainUntilItChanges(): void {
    $this->connected();
    $this->site->name = 'GoodDeal Outlet';
    $this->deltaQa->refuse('PUT site', 400, 'VALIDATION_ERROR');

    $this->link()->declareIfChanged();
    $this->link()->declareIfChanged();

    self::assertSame(['PUT site'], $this->deltaQa->calls);
    self::assertCount(1, $this->logged);
    self::assertInstanceOf(ValidationErrorException::class, $this->logged[0]);
  }

  // The calls it only carries.

  public function testTheStateReadInTheBackgroundStaysWhenDeltaQaCannotAnswer(): void {
    $this->connected();
    $this->link()->verifyNow();
    $this->deltaQa->checkFinishes(1);
    self::assertTrue($this->link()->refresh());
    self::assertSame(1, $this->link()->judgement()?->pages);

    $this->deltaQa->everyPageIsJudged();
    $this->deltaQa->cut('GET site');
    self::assertFalse($this->link()->refresh());
    self::assertSame(1, $this->link()->judgement()?->pages);
    self::assertCount(1, $this->logged);
    self::assertInstanceOf(TransportException::class, $this->logged[0]);

    $this->deltaQa->accept('GET site');
    self::assertTrue($this->link()->refresh());
    self::assertNull($this->link()->judgement());
  }

  public function testALinkLostInTheBackgroundIsLoggedOnce(): void {
    $this->connected();
    $this->deltaQa->removeSite();

    self::assertFalse($this->link()->refresh());
    self::assertFalse($this->link()->refresh());
    $this->link()->declareIfChanged();

    self::assertCount(1, $this->logged);
    self::assertSame(Unlinked::Removed, $this->link()->unlinked());
  }

  public function testTheBoxesAreSetAtDeltaQa(): void {
    $this->connected();

    $this->link()->setAutoVerify(new AutoVerify(TRUE, FALSE, FALSE));

    self::assertSame(['core' => TRUE, 'extensions' => FALSE, 'theme' => FALSE], $this->deltaQa->boxes);
  }

  public function testThePhotoIsTheOneOfTheHomePageAsItWasLinked(): void {
    $this->connected();
    // A plugin of languages gives another home page to each person.
    $this->site->url = 'https://gooddeal.example/fr/';

    self::assertSame('photo of ' . GoodDeal::URL, $this->link()->homePhoto()->bytes);
  }

  private function link(): SiteLink {
    return $this->extension->link;
  }

  /** A person connects the site in the window, while this process does something else. */
  private function isConnectedElsewhereTo(string $workspace): void {
    $this->deltaQa->workspace = $workspace;
    $this->inAnotherProcess(function (): void {
      self::assertNull($this->connect());
    });
  }

  /**
   * @return \Closure(): void
   */
  private function anotherProcessThatReadTheSiteAsksForItsState(): \Closure {
    $this->inAnotherProcess(fn () => self::assertNotNull($this->link()->linked()));

    return fn () => $this->inAnotherProcess(function (): void {
      $this->raised(fn () => $this->link()->readSite());
    });
  }

  private function assertLinkedToTheSiteOfNow(): void {
    self::assertSame($this->deltaQa->siteId, $this->link()->linked()?->id);
    self::assertNull($this->link()->unlinked());
    self::assertArrayHasKey($this->connections->stored->refreshToken ?? '', $this->deltaQa->grants);
    self::assertSame([], $this->logged);
  }

  /**
   * @phpstan-impure
   */
  private function failedCheck(): ?FailedCheck {
    return $this->link()->failedCheck();
  }

  /** An update is made, checked, and its result read: one page changed. */
  private function isUpdated(string $key, string $version): void {
    $this->site->moves($key, $version);
    $this->extension->updates->report();
    $this->deltaQa->checkFinishes(1);
    $this->link()->readSite();
  }

  /**
   * @phpstan-impure
   */
  private function checkStatus(): CheckStatus {
    return $this->link()->statusOf($this->link()->readSite());
  }

}
