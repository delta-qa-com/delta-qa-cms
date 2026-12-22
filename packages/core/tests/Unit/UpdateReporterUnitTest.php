<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Tests\Unit;

use DeltaQa\Cms\Core\Exception\PlanLimitReachedException;
use DeltaQa\Cms\Core\Exception\SiteVerificationBusyException;
use DeltaQa\Cms\Core\Exception\TransportException;
use DeltaQa\Cms\Core\Failure\FailureKind;
use DeltaQa\Cms\Core\Link\CheckStatus;
use DeltaQa\Cms\Core\Link\Kept;
use DeltaQa\Cms\Core\Link\Unlinked;
use DeltaQa\Cms\Core\Model\UpdateKind;
use DeltaQa\Cms\Core\Tests\Support\ExtensionTestCase;
use DeltaQa\Cms\Core\Updates\Software;
use DeltaQa\Cms\Core\Updates\UntoldUpdates;
use DeltaQa\Cms\Core\Updates\UpdateReporter;

/**
 * The updates told to Delta-QA: each once, whatever made it, and none lost.
 */
final class UpdateReporterUnitTest extends ExtensionTestCase {

  private const WOO = 'woocommerce/woocommerce.php';

  private const YOAST = 'yoast/yoast.php';

  protected function setUp(): void {
    parent::setUp();
    $this->connected();
  }

  // What is an update.

  public function testNothingMovedIsNothingTold(): void {
    self::assertNull($this->updates()->report());

    self::assertSame([], $this->deltaQa->calls);
  }

  public function testAnUpdateIsToldOnceAndLaunchesACheck(): void {
    $this->site->moves(self::WOO, '9.5');

    self::assertNull($this->updates()->report());
    self::assertNull($this->updates()->report());

    self::assertSame([self::said('EXTENSION', FALSE, ['WooCommerce', '9.4', '9.5'])], $this->deltaQa->updates);
    self::assertSame(CheckStatus::UnderWay, $this->extension->link->statusOf($this->extension->link->readSite()));
  }

  public function testWhatMovedTogetherIsOneUpdateThatLaunchesOneCheck(): void {
    $this->site->moves('wordpress', '7.2');
    $this->site->moves(self::WOO, '9.5');
    $this->site->moves('storefront', '4.7');

    self::assertNull($this->updates()->report());

    self::assertSame([
      self::said('CORE', FALSE, ['WordPress', '7.1', '7.2'], ['WooCommerce', '9.4', '9.5'], ['Storefront', '4.6', '4.7']),
    ], $this->deltaQa->updates);
    self::assertSame(1, $this->deltaQa->checks);
  }

  public function testOneSoftwareTheCmsUpdatedByItselfIsEnoughToSayTheUpdateIsAutomatic(): void {
    $this->site->moves(self::WOO, '9.5');
    $this->site->moves(self::YOAST, '24.1', automatic: TRUE);

    $this->updates()->report();

    self::assertSame([
      self::said('EXTENSION', TRUE, ['WooCommerce', '9.4', '9.5'], ['Yoast SEO', '24.0', '24.1']),
    ], $this->deltaQa->updates);
  }

  public function testAnUntickedBoxKeepsNothingElseFromBeingChecked(): void {
    $this->deltaQa->boxes['core'] = FALSE;
    $this->site->moves('wordpress', '7.2', automatic: TRUE);
    $this->site->moves(self::WOO, '9.5');

    $this->updates()->report();

    // The box that launches the check comes first, and only what it holds says whether a person made the update.
    self::assertSame([
      self::said('EXTENSION', FALSE, ['WooCommerce', '9.4', '9.5'], ['WordPress', '7.1', '7.2']),
    ], $this->deltaQa->updates);
    self::assertSame(1, $this->deltaQa->checks);
  }

  public function testMoreThanTwentyUpdatesAreToldByCallsOneCheckCovers(): void {
    $this->manyMove(45);

    self::assertNull($this->updates()->report());

    self::assertSame([20, 20, 5], array_map(static fn (array $update): int => count((array) ($update['items'] ?? [])), $this->deltaQa->updates));
    self::assertSame(1, $this->deltaQa->checks);
    self::assertSame([], $this->logged);

    $this->deltaQa->checkFinishes();
    $this->clock->pass(300);
    self::assertNull($this->updates()->report());
    self::assertCount(3, $this->deltaQa->updates);
  }

  public function testAnExtensionInstalledOrRemovedIsNoUpdate(): void {
    $this->site->install(new Software(UpdateKind::Extension, 'forms/forms.php', 'Forms', '1.0'));
    $this->site->remove(self::YOAST);
    $this->updates()->report();
    self::assertSame([], $this->deltaQa->updates);

    $this->site->moves('forms/forms.php', '1.1');
    $this->site->install(new Software(UpdateKind::Extension, self::YOAST, 'Yoast SEO', '25.0'));
    $this->updates()->report();

    self::assertSame([self::said('EXTENSION', FALSE, ['Forms', '1.0', '1.1'])], $this->deltaQa->updates);
  }

  public function testAVersionPutBackIsTold(): void {
    $this->site->moves(self::WOO, '9.3');

    $this->updates()->report();

    self::assertSame([self::said('EXTENSION', FALSE, ['WooCommerce', '9.4', '9.3'])], $this->deltaQa->updates);
  }

  public function testAnUpdateUndoneBeforeItIsToldIsNoUpdate(): void {
    $this->site->moves(self::WOO, '9.5');
    $this->site->moves(self::WOO, '9.4');

    $this->updates()->report();

    self::assertSame([], $this->deltaQa->updates);
  }

  public function testSoftwareWhoseFilesAreBeingReplacedIsNotForgotten(): void {
    $this->site->moves(self::WOO, NULL);
    self::assertNull($this->updates()->report());

    $this->site->moves(self::WOO, '9.5');
    $this->updates()->report();

    self::assertSame([self::said('EXTENSION', FALSE, ['WooCommerce', '9.4', '9.5'])], $this->deltaQa->updates);
  }

  public function testAnExtensionTheSiteDoesNotRunIsNotFollowed(): void {
    $this->site->moves(self::WOO, '9.4', active: FALSE);
    $this->updates()->report();
    $this->site->moves(self::WOO, '9.5', active: FALSE);
    $this->updates()->report();
    $this->site->moves(self::WOO, '9.5');
    $this->updates()->report();

    self::assertSame([], $this->deltaQa->updates);
  }

  public function testAnExtensionItsOwnUpdateStoppedIsTold(): void {
    $this->site->moves(self::WOO, '9.5', active: FALSE);

    $this->updates()->report();

    self::assertSame([self::said('EXTENSION', FALSE, ['WooCommerce', '9.4', '9.5'])], $this->deltaQa->updates);
  }

  public function testAnUntickedBoxLaunchesNothingAndTheUpdateIsNotToldAgain(): void {
    $this->deltaQa->boxes['extensions'] = FALSE;
    $this->site->moves(self::WOO, '9.5');

    self::assertNull($this->updates()->report());
    self::assertNull($this->updates()->report());

    self::assertCount(1, $this->deltaQa->updates);
    self::assertFalse($this->deltaQa->isChecking());
    self::assertNull($this->updates()->refused());
  }

  public function testALongNameIsToldCut(): void {
    $this->site->install(new Software(UpdateKind::Extension, 'long', str_repeat('é', 101), '1'));
    $this->updates()->report();
    $this->site->moves('long', '2');

    $this->updates()->report();

    self::assertSame([self::said('EXTENSION', FALSE, [str_repeat('é', 99) . '…', '1', '2'])], $this->deltaQa->updates);
  }

  // What cannot be told now.

  public function testWhileACheckVisitsTheSiteTheUpdateWaitsWithoutAlarmThenIsTold(): void {
    $this->site->moves(self::WOO, '9.5');
    $this->updates()->report();
    $this->site->moves(self::YOAST, '24.1');

    self::assertSame(300, $this->updates()->report());
    self::assertNull($this->updates()->waiting());
    self::assertInstanceOf(SiteVerificationBusyException::class, $this->logged[0]);

    $this->clock->pass(299);
    self::assertSame(1, $this->updates()->report());
    self::assertCount(2, $this->deltaQa->updates);

    $this->deltaQa->checkFinishes();
    $this->clock->pass(1);
    self::assertNull($this->updates()->report());
    self::assertSame(self::said('EXTENSION', FALSE, ['Yoast SEO', '24.0', '24.1']), $this->deltaQa->updates[2]);
    self::assertTrue($this->deltaQa->isChecking());
  }

  public function testACheckThatNeverEndsIsSaidAfterTwoHours(): void {
    $this->deltaQa->checkIsLaunchedThere();
    $this->site->moves(self::WOO, '9.5');
    $this->updates()->report();
    self::assertNull($this->late());

    $this->clock->pass(7200);
    $this->updates()->report();

    self::assertSame(['WooCommerce 9.4 → 9.5'], $this->updates()->waiting()?->names);
    self::assertSame(['WooCommerce 9.4 → 9.5'], $this->late()?->names);
  }

  public function testAnUpdateDeltaQaCannotTakeIsLateAfterTwoHours(): void {
    $this->deltaQa->cut('GET site');
    $this->site->moves(self::WOO, '9.5');
    $this->updates()->report();
    self::assertNotNull($this->updates()->waiting());

    $this->clock->pass(7199);
    self::assertNull($this->late());

    $this->clock->pass(1);
    self::assertSame(['WooCommerce 9.4 → 9.5'], $this->late()?->names);
  }

  public function testDeltaQaOutOfReachIsTriedAgainForTwoHoursThenEveryHourAndNothingIsLost(): void {
    $this->deltaQa->cut('GET site');
    $this->site->moves(self::WOO, '9.5');
    $waits = [];
    for ($try = 1; $try <= 26; ++$try) {
      $wait = $this->updates()->report();
      self::assertNotNull($wait);
      $waits[] = $wait;
      $this->clock->pass($wait);
    }

    self::assertSame([...array_fill(0, 24, 300), 3600, 3600], $waits);
    self::assertSame(FailureKind::Passing, $this->updates()->waiting()?->failure->kind);
    self::assertCount(1, $this->logged, 'The same failure is written once');

    $this->deltaQa->accept('GET site');
    self::assertNull($this->updates()->report());
    self::assertSame([self::said('EXTENSION', FALSE, ['WooCommerce', '9.4', '9.5'])], $this->deltaQa->updates);
    self::assertNull($this->updates()->waiting());
  }

  public function testDeltaQaSaysWhenToComeBack(): void {
    $this->site->moves(self::WOO, '9.5');

    $this->deltaQa->refuse('GET site', 503, 'SERVER_STARTING', 30);
    self::assertSame(300, $this->updates()->report());

    $this->clock->pass(300);
    $this->deltaQa->refuse('GET site', 503, 'SERVER_STARTING', 900);
    self::assertSame(900, $this->updates()->report());
  }

  public function testARefusedAccessKeepsTheUpdateAndIsSaidAtOnce(): void {
    $this->deltaQa->refuse('GET site', 403, 'INSUFFICIENT_ROLE');
    $this->site->moves(self::WOO, '9.5');

    self::assertSame(3600, $this->updates()->report());
    self::assertSame('INSUFFICIENT_ROLE', $this->updates()->waiting()?->failure->code);
    self::assertSame('INSUFFICIENT_ROLE', $this->late()?->failure->code);

    $this->deltaQa->accept('GET site');
    $this->clock->pass(3600);
    self::assertNull($this->updates()->report());
    self::assertCount(1, $this->deltaQa->updates);
  }

  public function testWhatWasTakenBeforeTheFailureIsNotToldAgain(): void {
    $this->manyMove(22);
    $this->deltaQa->cut('POST updates', passing: 1);

    self::assertSame(300, $this->updates()->report());
    self::assertSame(['Plugin 21 1.0 → 1.1', 'Plugin 22 1.0 → 1.1'], $this->updates()->waiting()?->names);

    $this->deltaQa->accept('POST updates');
    $this->deltaQa->checkFinishes();
    $this->clock->pass(300);
    self::assertNull($this->updates()->report());

    self::assertCount(2, $this->deltaQa->updates);
    self::assertSame(self::said('EXTENSION', FALSE, ['Plugin 21', '1.0', '1.1'], ['Plugin 22', '1.0', '1.1']), $this->deltaQa->updates[1]);
  }

  public function testAnUpdateTakenWhoseAnswerWasLostIsNotCheckedTwice(): void {
    $this->deltaQa->losesTheAnswerTo('POST updates');
    $this->site->moves(self::WOO, '9.5');
    self::assertSame(300, $this->updates()->report());
    self::assertSame(FailureKind::Passing, $this->updates()->waiting()?->failure->kind);

    // The check it launched is still under way at the next try, and Delta-QA out of reach at the one after.
    $this->clock->pass(300);
    self::assertSame(300, $this->updates()->report());
    $this->deltaQa->checkFinishes(1);
    $this->deltaQa->cut('GET site');
    $this->clock->pass(300);
    self::assertSame(300, $this->updates()->report());

    $this->deltaQa->accept('GET site');
    $this->clock->pass(300);
    self::assertNull($this->updates()->report());
    self::assertNull($this->updates()->waiting());
    self::assertSame(1, $this->deltaQa->checks);
  }

  public function testAnUpdateThatMovedAgainSinceTheAnswerWasLostIsTold(): void {
    $this->deltaQa->losesTheAnswerTo('POST updates');
    $this->site->moves(self::WOO, '9.5');
    $this->updates()->report();
    $this->deltaQa->checkFinishes();
    $this->site->moves(self::WOO, '9.6');

    $this->clock->pass(300);
    self::assertNull($this->updates()->report());

    self::assertSame(self::said('EXTENSION', FALSE, ['WooCommerce', '9.4', '9.6']), $this->deltaQa->updates[1]);
    self::assertSame(2, $this->deltaQa->checks);
  }

  public function testOnlyWhatTheCheckNamesIsTakenAsTold(): void {
    $this->deltaQa->losesTheAnswerTo('POST updates');
    $this->site->moves(self::WOO, '9.5');
    $this->updates()->report();
    $this->deltaQa->checkFinishes();
    $this->site->moves(self::YOAST, '24.1');

    $this->clock->pass(300);
    self::assertNull($this->updates()->report());

    self::assertSame(self::said('EXTENSION', FALSE, ['Yoast SEO', '24.0', '24.1']), $this->deltaQa->updates[1]);
    self::assertSame(2, $this->deltaQa->checks);
  }

  public function testTheSameUpdateMadeAgainIsNotTakenForTheOneOfBefore(): void {
    $this->site->moves(self::WOO, '9.5');
    $this->updates()->report();
    $this->deltaQa->checkFinishes();
    // Put back while its box is unticked: no check names it.
    $this->deltaQa->boxes['extensions'] = FALSE;
    $this->site->moves(self::WOO, '9.4');
    $this->updates()->report();
    $this->deltaQa->boxes['extensions'] = TRUE;

    $this->deltaQa->cut('GET site');
    $this->site->moves(self::WOO, '9.5');
    self::assertSame(300, $this->updates()->report());
    $this->deltaQa->accept('GET site');
    $this->deltaQa->cut('POST updates');
    $this->clock->pass(300);
    self::assertSame(300, $this->updates()->report());
    $this->deltaQa->accept('POST updates');
    $this->clock->pass(300);
    self::assertNull($this->updates()->report());

    self::assertSame(2, $this->deltaQa->checks);
  }

  public function testAClockPutBackDoesNotStopTheUpdates(): void {
    $month = 30 * 86400;
    $this->clock->pass($month);
    $this->deltaQa->cut('GET site');
    $this->site->moves(self::WOO, '9.5');
    $this->updates()->report();

    $this->clock->pass(-$month);
    self::assertSame(300, $this->updates()->report());
    $this->clock->pass(7200);
    self::assertSame(3600, $this->updates()->report());
    self::assertNotNull($this->late());
  }

  public function testAtMostFiveUpdatesAreNamed(): void {
    $this->manyMove(7);
    $this->deltaQa->cut('GET site');

    $this->updates()->report();

    $waiting = $this->updates()->waiting();
    self::assertNotNull($waiting);
    self::assertCount(5, $waiting->names);
    self::assertTrue($waiting->more);
  }

  public function testALostLinkIsNotTriedAgainAndTheUpdateIsToldOnceTheSiteIsLinkedAgain(): void {
    $this->deltaQa->withdrawAccess();
    $this->site->moves(self::WOO, '9.5');

    self::assertNull($this->updates()->report());
    self::assertNull($this->updates()->waiting());
    self::assertSame(Unlinked::Withdrawn, $this->extension->link->unlinked());

    $this->connect();
    $this->updates()->report();
    self::assertCount(1, $this->deltaQa->updates);
  }

  // What Delta-QA refuses.

  public function testARefusedUpdateIsSaidUntilACheckFollowsIt(): void {
    $this->deltaQa->refuse('POST updates', 402, 'PLAN_LIMIT_REACHED');
    $this->site->moves(self::WOO, '9.5');
    self::assertNull($this->updates()->report());
    $this->site->moves(self::YOAST, '24.1');
    self::assertNull($this->updates()->report());

    $refused = $this->updates()->refused();
    self::assertNotNull($refused);
    self::assertSame(['WooCommerce 9.4 → 9.5', 'Yoast SEO 24.0 → 24.1'], $refused->names);
    self::assertSame('PLAN_LIMIT_REACHED', $refused->failure->code);
    self::assertInstanceOf(PlanLimitReachedException::class, $this->logged[0]);

    // An unticked box launches no check: the refused updates still wait for one.
    $this->deltaQa->accept('POST updates');
    $this->deltaQa->boxes['theme'] = FALSE;
    $this->site->moves('storefront', '4.7');
    $this->updates()->report();
    self::assertNotNull($this->updates()->refused());

    $this->updates()->checkNow();
    self::assertNull($this->updates()->refused());
  }

  public function testAnUpdateOfASiteSuspendedAtDeltaQaIsSaid(): void {
    $this->deltaQa->suspends();
    $this->site->moves(self::WOO, '9.5');

    self::assertNull($this->updates()->report());

    $refused = $this->updates()->refused();
    self::assertSame('SITE_NOT_ACTIVE', $refused?->failure->code);
    self::assertSame(FailureKind::Refused, $refused->failure->kind);
    self::assertSame(['WooCommerce 9.4 → 9.5'], $refused->names);
  }

  public function testTheUpdatesOfASuspendedSiteWhoseBoxIsUntickedAreNotSaid(): void {
    $this->deltaQa->suspends();
    $this->deltaQa->boxes['extensions'] = FALSE;
    $this->site->moves(self::WOO, '9.5');

    $this->updates()->report();

    self::assertNull($this->updates()->refused());
  }

  public function testARefusedUpdateIsNoLongerSaidOnceACheckLaunchedAtDeltaQaFinished(): void {
    $this->deltaQa->refuse('POST updates', 402, 'PLAN_LIMIT_REACHED');
    $this->site->moves(self::WOO, '9.5');
    $this->updates()->report();
    $this->extension->link->readSite();
    self::assertNotNull($this->updates()->refused());

    $this->deltaQa->checkIsLaunchedThere();
    $this->deltaQa->checkFinishes();
    $this->extension->link->readSite();

    self::assertNull($this->updates()->refused());
  }

  public function testACopyOfTheSiteSaysNothingOfTheUpdatesOfTheOriginal(): void {
    $this->deltaQa->refuse('POST updates', 402, 'PLAN_LIMIT_REACHED');
    $this->site->moves(self::WOO, '9.5');
    $this->updates()->report();
    $this->deltaQa->cut('GET site');
    $this->site->moves(self::YOAST, '24.1');
    $this->updates()->report();
    $this->clock->pass(7200);
    self::assertNotNull($this->updates()->refused());
    self::assertNotNull($this->late());

    $this->site->address = 'https://staging.gooddeal.example';
    $copy = $this->updates();

    self::assertNull($copy->refused());
    self::assertNull($copy->waiting());
    self::assertNull($copy->late());
  }

  // A check asked by a person.

  public function testACheckAskedByAPersonNamesWhatHasJustMoved(): void {
    $this->site->moves(self::WOO, '9.5');

    $this->updates()->checkNow();
    $this->deltaQa->checkFinishes(1);

    self::assertSame(['WooCommerce 9.4 → 9.5'], $this->extension->link->readSite()->lastVerification?->launches);
    self::assertNotContains('POST verifications', $this->deltaQa->calls);
  }

  public function testACheckAskedByAPersonIsTheOneTheFirstCallLaunched(): void {
    $this->manyMove(20);
    $this->deltaQa->boxes['theme'] = FALSE;
    $this->site->moves('storefront', '4.7');

    $this->updates()->checkNow();

    self::assertSame(['EXTENSION', 'THEME'], array_column($this->deltaQa->updates, 'kind'));
    self::assertNotContains('POST verifications', $this->deltaQa->calls);
  }

  public function testACheckAskedByAPersonIsLaunchedWhenNothingMovedOrItsBoxIsUnticked(): void {
    $this->updates()->checkNow();
    self::assertTrue($this->deltaQa->isChecking());
    $this->deltaQa->checkFinishes();

    $this->deltaQa->boxes['extensions'] = FALSE;
    $this->site->moves(self::WOO, '9.5');
    $this->updates()->checkNow();
    self::assertTrue($this->deltaQa->isChecking());
  }

  public function testACheckAskedByAPersonDoesNotWaitForTheNextTry(): void {
    $this->deltaQa->cut('GET site');
    $this->site->moves(self::WOO, '9.5');
    $this->updates()->report();
    $this->deltaQa->accept('GET site');

    $this->updates()->checkNow();

    self::assertCount(1, $this->deltaQa->updates);
    self::assertNull($this->updates()->report());
  }

  public function testAnUpdateMadeWhileACheckRunsIsStillToldAfterACheckAskedByAPerson(): void {
    $this->deltaQa->checkIsLaunchedThere();
    $this->site->moves(self::WOO, '9.5');

    $this->updates()->checkNow();
    self::assertSame(300, $this->updates()->report());

    $this->deltaQa->checkFinishes();
    $this->clock->pass(300);
    $this->updates()->report();
    self::assertTrue($this->deltaQa->isChecking());
  }

  public function testACheckThatCannotBeLaunchedSaysWhyToThePerson(): void {
    $this->deltaQa->cut('GET site');

    self::assertInstanceOf(TransportException::class, $this->raised(fn () => $this->updates()->checkNow()));
  }

  // A site nothing happens to.

  public function testASiteWithoutAnyUpdateForAQuarterIsStillCheckedAfterTheNextOne(): void {
    for ($hour = 0; $hour < 24 * 91; ++$hour) {
      $this->clock->pass(3600);
      self::assertNull($this->updates()->report());
    }
    self::assertSame(['token' => 12, 'GET site' => 12], array_count_values($this->deltaQa->calls), 'The site is read once a week');

    $this->site->moves(self::WOO, '9.5', automatic: TRUE);
    $this->updates()->report();

    self::assertTrue($this->deltaQa->isChecking());
  }

  public function testAnAccessThatCouldNotBeUsedIsTriedAgainTheNextTime(): void {
    $this->clock->pass(86400 * 8);
    $this->deltaQa->cut('token');
    self::assertNull($this->updates()->report());

    $this->deltaQa->accept('token');
    $this->clock->pass(3600);
    self::assertNull($this->updates()->report());

    self::assertSame(['token', 'token', 'GET site'], $this->deltaQa->calls);
    self::assertNotNull($this->extension->link->linked());
  }

  public function testAnAccessLeftUnusedForTooLongIsSaidBeforeTheNextUpdate(): void {
    $this->clock->pass(86400 * 90);

    self::assertNull($this->updates()->report());

    self::assertSame(Unlinked::Withdrawn, $this->extension->link->unlinked());
  }

  public function testVersionsAreNotedAnewWhenNoneWereEver(): void {
    $this->memory->forget(Kept::Told);
    $this->site->moves(self::WOO, '9.5');
    $this->updates()->report();
    self::assertSame([], $this->deltaQa->updates);

    $this->site->moves(self::WOO, '9.6');
    $this->updates()->report();
    self::assertSame([self::said('EXTENSION', FALSE, ['WooCommerce', '9.5', '9.6'])], $this->deltaQa->updates);
  }

  private function updates(): UpdateReporter {
    return $this->extension->updates;
  }

  /**
   * @phpstan-impure
   */
  private function late(): ?UntoldUpdates {
    return $this->updates()->late();
  }

  /** This many extensions, « Plugin 1 » and the next ones, move from 1.0 to 1.1. */
  private function manyMove(int $extensions): void {
    foreach (range(1, $extensions) as $n) {
      $this->site->install(new Software(UpdateKind::Extension, 'plugin-' . $n, 'Plugin ' . $n, '1.0'));
    }
    $this->updates()->report();
    foreach (range(1, $extensions) as $n) {
      $this->site->moves('plugin-' . $n, '1.1');
    }
  }

  /**
   * @param array{string, string, string} ...$items
   *
   * @return array{kind: string, automatic: bool, items: list<array{name: string, from: string, to: string}>}
   */
  private static function said(string $kind, bool $automatic, array ...$items): array {
    return [
      'kind' => $kind,
      'automatic' => $automatic,
      'items' => array_values(array_map(static fn (array $item): array => ['name' => $item[0], 'from' => $item[1], 'to' => $item[2]], $items)),
    ];
  }

}
