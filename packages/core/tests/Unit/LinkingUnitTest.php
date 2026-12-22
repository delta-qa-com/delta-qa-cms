<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Tests\Unit;

use DeltaQa\Cms\Core\Exception\OAuthErrorException;
use DeltaQa\Cms\Core\Exception\PlanLimitReachedException;
use DeltaQa\Cms\Core\Exception\ServerStartingException;
use DeltaQa\Cms\Core\Exception\SiteAddressPrivateException;
use DeltaQa\Cms\Core\Link\CheckStatus;
use DeltaQa\Cms\Core\Link\Unlinked;
use DeltaQa\Cms\Core\Tests\Support\ExtensionTestCase;
use DeltaQa\Cms\Core\Tests\Support\GoodDeal;

/**
 * The window that links the site: what it leaves at Delta-QA and in the CMS, whether it ends well or not.
 */
final class LinkingUnitTest extends ExtensionTestCase {

  public function testAFirstLinkGivesDeltaQaTheSiteAndItsPagesThenChecksIt(): void {
    self::assertNull($this->connect());

    self::assertSame(GoodDeal::URL, $this->extension->link->linked()?->url);
    self::assertSame(['name' => 'GoodDeal', 'cms' => 'WORDPRESS', 'cmsVersion' => '7.1', 'language' => 'fr-FR', 'timezone' => 'Europe/Paris'], $this->deltaQa->declared);
    self::assertSame([GoodDeal::URL, GoodDeal::URL . 'page-2/'], $this->deltaQa->pages);
    self::assertTrue($this->deltaQa->isChecking());
    self::assertSame(CheckStatus::UnderWay, $this->extension->link->statusOf($this->extension->link->readSite()));
    self::assertNull($this->extension->link->unlinked());
  }

  public function testASiteOfMoreTypesThanDeltaQaListsGivesTheFirstOnes(): void {
    $this->site->pageCount = 130;

    $this->connect();

    self::assertCount(100, $this->deltaQa->pages);
    self::assertSame(GoodDeal::URL, $this->deltaQa->pages[0]);
  }

  public function testTheFirstCheckCoversTheVersionsOfTheDay(): void {
    $this->connect();

    self::assertNull($this->extension->updates->report());
    self::assertSame([], $this->deltaQa->updates);
  }

  public function testASiteThatHasPagesKeepsThemAndIsNotCheckedAgain(): void {
    $this->connected();
    $this->deltaQa->pages = [GoodDeal::URL . 'added-by-a-person/'];

    self::assertNull($this->connect());

    self::assertSame([GoodDeal::URL . 'added-by-a-person/'], $this->deltaQa->pages);
    self::assertFalse($this->deltaQa->isChecking());
  }

  public function testASiteEmptiedOfItsPagesReceivesThemAgainAndIsChecked(): void {
    $this->connected();
    $this->deltaQa->removePages();

    $this->connect();

    self::assertCount(2, $this->deltaQa->pages);
    self::assertTrue($this->deltaQa->isChecking());
  }

  public function testASiteWithPagesNeverCheckedIsChecked(): void {
    $this->deltaQa->knows(GoodDeal::URL, [GoodDeal::URL . 'added-by-a-person/']);

    $this->connect();

    self::assertSame([GoodDeal::URL . 'added-by-a-person/'], $this->deltaQa->pages);
    self::assertTrue($this->deltaQa->isChecking());
  }

  public function testWhatMovedWhileTheSiteWasNotLinkedIsToldAfterwards(): void {
    $this->connected();
    $this->deltaQa->withdrawAccess();
    $this->raised(fn () => $this->extension->link->readSite());
    $this->site->moves('woocommerce/woocommerce.php', '9.5');

    $this->connect();
    $this->extension->updates->report();

    self::assertSame([['kind' => 'EXTENSION', 'automatic' => FALSE, 'items' => [['name' => 'WooCommerce', 'from' => '9.4', 'to' => '9.5']]]], $this->deltaQa->updates);
  }

  public function testAPersonWhoRefusesChangesNothing(): void {
    $this->connected();
    $grants = $this->deltaQa->grants;
    $pending = $this->extension->linking->authorize(self::RETURN);

    $refused = $this->raised(fn () => $this->extension->linking->connect($pending, ['state' => $pending->state, 'error' => 'access_denied']));

    self::assertInstanceOf(OAuthErrorException::class, $refused);
    self::assertSame($grants, $this->deltaQa->grants);
    self::assertNotNull($this->extension->link->readSite()->lastVerification);
  }

  public function testASiteDeltaQaRefusesIsNotLinkedAndItsNewConnectionIsWithdrawn(): void {
    $this->deltaQa->refuse('POST /sites', 422, 'SITE_ADDRESS_PRIVATE');

    $refused = $this->raised(fn () => $this->connect());

    self::assertInstanceOf(SiteAddressPrivateException::class, $refused);
    self::assertNull($this->extension->link->linked());
    self::assertNull($this->connections->stored);
    self::assertSame([], $this->deltaQa->grants);
    self::assertSame([], $this->memory->kept);
  }

  public function testAWindowThatFailsLeavesTheLinkOfBeforeAsItWas(): void {
    $this->connected();
    $connection = $this->connections->stored;
    $this->deltaQa->refuse('GET pages', 503, 'SERVER_STARTING');

    $refused = $this->raised(fn () => $this->connect());

    self::assertInstanceOf(ServerStartingException::class, $refused);
    self::assertSame($connection, $this->connections->stored);
    self::assertCount(1, $this->deltaQa->grants);
    self::assertNotNull($this->extension->link->readSite()->lastVerification);
  }

  public function testASiteThatCannotSayItsPagesIsNotLinked(): void {
    $this->site->pagesFailure = new \UnexpectedValueException('No address for a page');

    try {
      $this->connect();
      self::fail('The failure of the CMS was hidden');
    }
    catch (\UnexpectedValueException $failure) {
      self::assertSame('No address for a page', $failure->getMessage());
    }

    self::assertNull($this->extension->link->linked());
    self::assertSame([], $this->deltaQa->grants);
  }

  public function testANewConnectionWithdrawsTheOneItReplaces(): void {
    $this->connected();

    $this->connect();

    self::assertCount(1, $this->deltaQa->grants);
    self::assertArrayHasKey($this->connections->stored->refreshToken ?? '', $this->deltaQa->grants);
  }

  public function testACopyOfTheSiteConnectedOnItsOwnLeavesTheConnectionOfTheOriginal(): void {
    $this->connected();
    $original = $this->connections->stored->refreshToken ?? '';
    $this->site->address = 'https://staging.gooddeal.example';
    $this->site->url = 'https://staging.gooddeal.example/';

    $this->connect();

    self::assertCount(2, $this->deltaQa->grants);
    self::assertArrayHasKey($original, $this->deltaQa->grants);
    self::assertSame('https://staging.gooddeal.example/', $this->extension->link->linked()?->url);
  }

  public function testAFirstCheckDeltaQaRefusesLeavesTheSiteLinkedAndSaysWhy(): void {
    $this->deltaQa->refuse('POST verifications', 402, 'PLAN_LIMIT_REACHED');

    self::assertInstanceOf(PlanLimitReachedException::class, $this->connect());

    self::assertNotNull($this->extension->link->linked());
    self::assertSame(CheckStatus::NeverChecked, $this->extension->link->statusOf($this->extension->link->readSite()));
    self::assertNull($this->extension->updates->report());
    self::assertSame([], $this->deltaQa->updates);
  }

  public function testEachWindowRegistersItsOwnClient(): void {
    $first = $this->extension->linking->authorize(self::RETURN);
    $second = $this->extension->linking->authorize(self::RETURN);

    self::assertNotSame($first->clientId, $second->clientId);
  }

  public function testASiteLinkedAgainForgetsWhyItWasNot(): void {
    $this->connected();
    $this->deltaQa->removeSite();
    $this->raised(fn () => $this->extension->link->readSite());
    self::assertSame(Unlinked::Removed, $this->extension->link->unlinked());

    $this->connect();

    self::assertNull($this->extension->link->unlinked());
  }

}
