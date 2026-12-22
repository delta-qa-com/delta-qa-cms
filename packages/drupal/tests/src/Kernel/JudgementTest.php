<?php

declare(strict_types=1);

namespace Drupal\Tests\delta_qa\Kernel;

use Drupal\Core\Cache\CacheTagsChecksumInterface;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\delta_qa\StateMemory;
use Drupal\user\Entity\Role;
use Drupal\user\RoleInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Matcher\RequestMatcherInterface;

/**
 * What every page of the admin says of the site, whatever the page is about.
 *
 * @group delta_qa
 */
#[Group('delta_qa')]
#[RunTestsInSeparateProcesses]
final class JudgementTest extends DeltaQaKernelTestBase {

  private const REVIEW = 'Delta-QA: 2 pages changed after Token 8.x-1.18. Review the change: an enhancement, or a regression? Review the changes';

  /**
   * A page of the admin that is not about updates.
   */
  private const ELSEWHERE = '/admin/config/system/site-information';

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['breakpoint', 'toolbar'];

  /**
   * {@inheritdoc}
   */
  public function register(ContainerBuilder $container): void {
    parent::register($container);
    $container->setParameter('http.response.debug_cacheability_headers', TRUE);
  }

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->signsIn([...self::ADMINISTRATOR, 'access toolbar']);
    $this->connected();
  }

  /**
   * An update is told, and its check found changes on two pages.
   */
  private function twoPagesChanged(): void {
    $this->updated('delta_qa_test_token', '8.x-1.18');
    $this->cron();
    $this->deltaQa->checkFinishes(2);
    $this->clock->pass(120);
    $this->deltaQa->calls = [];
  }

  /**
   * The item of the module in the toolbar, as a person sees it.
   *
   * @return string|null
   *   Its text; NULL when there is none.
   */
  private function toolbar(): ?string {
    return $this->getSession()->getPage()->find('css', '#toolbar-administration [data-delta-qa-toolbar]')?->getText();
  }

  /**
   * Pages changed after an update: the admin says it, one page late at most.
   */
  public function testSaysWhatChanged(): void {
    $this->twoPagesChanged();

    $this->visit(self::ELSEWHERE);
    $this->assertSession()->statusMessageNotExists();
    self::assertSame('Delta-QA', $this->toolbar());
    self::assertSame(['GET site'], $this->deltaQa->calls, 'Read once the page is sent');

    $this->visit(self::ELSEWHERE);
    $this->assertSession()->statusMessageContains(self::REVIEW, 'warning');
    $this->assertSession()->elementsCount('css', 'a[href^="' . self::APP . '/comparisons/"][href$="?' . self::CAMPAIGN . 'notice"]', 1);
    self::assertSame('Delta-QA 1 A check is waiting for your review.', $this->toolbar());
    $this->assertSession()->elementAttributeContains('css', '.delta-qa-toolbar__badge', 'aria-hidden', 'true');
    $this->assertSession()->elementTextEquals('css', '[data-delta-qa-toolbar] .visually-hidden', 'A check is waiting for your review.');
    self::assertSame(['GET site'], $this->deltaQa->calls, 'Not read again before two minutes');

    $this->visit(self::ELSEWHERE);
    $this->assertSession()->pageTextContainsOnce('Delta-QA: 2 pages changed');
  }

  /**
   * One page changed after "Check now": no update is named.
   */
  public function testOnePageChanged(): void {
    $this->page();
    $this->getSession()->getPage()->pressButton('Check now');
    $this->deltaQa->checkFinishes(1);
    $this->stateOfTheSite();

    $this->visit(self::ELSEWHERE);

    $this->assertSession()->statusMessageContains('Delta-QA: a page changed at the latest check. Review the change: an enhancement, or a regression?', 'warning');
  }

  /**
   * Several checks to judge: the updates of all of them, the first five named.
   */
  public function testManyUpdates(): void {
    $checks = [
      'Token 8.x-1.18' => ['Token 8.x-1.18'],
      'Token 8.x-1.18, Drupal 11.5.1, Pathauto 8.x-1.13, Metatag 2.1.1, Webform 6.3.0' => [
        'Drupal 11.5.1',
        'Pathauto 8.x-1.13',
        'Metatag 2.1.1',
        'Webform 6.3.0',
      ],
      'Token 8.x-1.18, Drupal 11.5.1, Pathauto 8.x-1.13, Metatag 2.1.1, Webform 6.3.0 and others' => ['Gin 5.0.2'],
    ];
    foreach ($checks as $named => $updates) {
      $this->deltaQa->checkFinishes(1, $updates);
      $this->stateOfTheSite();

      $this->visit(self::ELSEWHERE);

      $this->assertSession()->statusMessageContains("Delta-QA: a page changed after $named. Review the change: an enhancement, or a regression?", 'warning');
    }
  }

  /**
   * The name of a module is a text: what looks like HTML in it is shown as is.
   */
  public function testNamesAreTexts(): void {
    $this->deltaQa->checkFinishes(1, ['Shop <script>alert(1)</script> & co 2.0']);
    $this->stateOfTheSite();

    $this->visit(self::ELSEWHERE);

    $this->assertSession()->responseContains('after Shop &lt;script&gt;alert(1)&lt;/script&gt; &amp; co 2.0.');
    $this->assertSession()->responseNotContains('<script>alert(1)');
  }

  /**
   * Judged in Delta-QA: the message and the 1 leave, one page late at most.
   */
  public function testLeavesOnceJudged(): void {
    $this->twoPagesChanged();
    $this->visit(self::ELSEWHERE);
    $this->deltaQa->everyPageIsJudged();
    $this->clock->pass(120);

    $this->visit(self::ELSEWHERE);
    $this->assertSession()->statusMessageExists('warning');
    $this->visit(self::ELSEWHERE);

    $this->assertSession()->statusMessageNotExists();
    self::assertSame('Delta-QA', $this->toolbar());
  }

  /**
   * The page of the module says it itself, and is the only one to read it.
   */
  public function testNotOnThePageOfTheModule(): void {
    $this->twoPagesChanged();
    $this->visit(self::ELSEWHERE);
    $this->clock->pass(120);
    $this->deltaQa->calls = [];

    $this->page();
    $this->assertSession()->statusMessageNotExists('warning');
    self::assertSame('to_review', $this->stateOfTheSite()['state']);

    self::assertSame(['GET site'], $this->deltaQa->calls, 'The script reads the site, nothing else does');
  }

  /**
   * Cron reads it too: the first page of the day already says it.
   */
  public function testReadByCron(): void {
    $this->twoPagesChanged();

    $this->cron();
    $this->visit(self::ELSEWHERE);

    $this->assertSession()->statusMessageContains(self::REVIEW, 'warning');
  }

  /**
   * The toolbar is drawn again when what it shows changes, never otherwise.
   */
  public function testDrawnAgainOnceItChanges(): void {
    $drawn = fn (): string => (string) $this->service('cache_tags.invalidator.checksum', CacheTagsChecksumInterface::class)->getCurrentChecksum([StateMemory::CACHE_TAG]);
    $before = $drawn();
    $this->config('system.site')->set('name', 'GoodDeal & fils')->save();
    $this->deltaQa->checkFails('SCAN_BOT_DETECTED');
    $this->clock->pass(120);

    $this->cron();
    self::assertSame('GoodDeal & fils', $this->deltaQa->declared['name']);
    self::assertSame($before, $drawn());

    $this->twoPagesChanged();
    $this->cron();
    self::assertNotSame($before, $drawn());
  }

  /**
   * A clock put back does not stop the admin from reading the site.
   */
  public function testClockPutBack(): void {
    $this->visit(self::ELSEWHERE);
    $this->deltaQa->checkFinishes(1);
    $this->clock->pass(-86400);

    $this->visit(self::ELSEWHERE);
    $this->visit(self::ELSEWHERE);

    $this->assertSession()->statusMessageContains('Delta-QA: a page changed at the latest check.', 'warning');
  }

  /**
   * A long task starts: its page says how far it is, and draws no message.
   *
   * @return string
   *   The address of that page.
   */
  private function longTask(): string {
    $request = Request::create(self::SITE . '/admin/modules', 'POST');
    foreach ($this->service('router.no_access_checks', RequestMatcherInterface::class)->matchRequest($request) as $name => $value) {
      $request->attributes->set((string) $name, $value);
    }
    return $this->answers($request, static function (): string {
      batch_set(['operations' => [['time', []]]]);
      $page = batch_process('/admin/modules');
      self::assertInstanceOf(RedirectResponse::class, $page);
      return $page->getTargetUrl();
    });
  }

  /**
   * In the pages of the site, an administrator sees the 1 of the toolbar alone.
   *
   * No message either that a page before them was to show, and did not.
   */
  public function testPagesOfTheSite(): void {
    $this->twoPagesChanged();
    $this->cron();
    $this->visit($this->longTask());
    $this->assertSession()->statusCodeEquals(200);

    $this->visit('/user');

    $this->assertSession()->statusCodeEquals(200);
    self::assertSame('Delta-QA 1 A check is waiting for your review.', $this->toolbar());
    $this->assertSession()->statusMessageNotExists();
    $this->clock->pass(120);
    $this->deltaQa->calls = [];
    $this->visit('/user');
    self::assertSame([], $this->deltaQa->calls, 'Only a page of the admin has the site read again');
  }

  /**
   * The pages visitors see say nothing, and stay in the caches as they were.
   */
  public function testNothingForVisitors(): void {
    $this->twoPagesChanged();
    $this->cron();
    $this->config('system.site')->set('page.front', '/user/login')->save();
    Role::create(['id' => RoleInterface::ANONYMOUS_ID, 'label' => 'Visitor'])->save();
    $this->setCurrentUser(\Drupal::entityTypeManager()->getStorage('user')->create(['uid' => 0]));

    $this->visit('/');

    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextNotContains('Delta-QA');
    $this->assertSession()->responseHeaderNotContains('X-Drupal-Cache-Tags', 'delta_qa');
  }

  /**
   * A person who does not administer the site sees nothing, and reads nothing.
   */
  public function testNothingForOthers(): void {
    $this->twoPagesChanged();
    $this->cron();
    $this->clock->pass(120);
    $this->deltaQa->calls = [];
    $this->signsIn(['access administration pages', 'administer modules', 'access toolbar']);

    $this->visit('/admin/modules');

    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->statusMessageNotExists();
    self::assertNull($this->toolbar());
    self::assertSame([], $this->deltaQa->calls);
  }

  /**
   * Delta-QA out of reach: the admin keeps what it read, the log says why.
   */
  public function testOutOfReach(): void {
    $this->twoPagesChanged();
    $this->visit(self::ELSEWHERE);
    $this->deltaQa->cut('GET site');
    $this->clock->pass(120);

    $this->visit(self::ELSEWHERE);
    $this->visit(self::ELSEWHERE);

    $this->assertSession()->statusMessageContains(self::REVIEW, 'warning');
    self::assertCount(1, $this->log);

    // Some servers make the browser wait for that call: not every two minutes.
    $this->clock->pass(899);
    $this->visit(self::ELSEWHERE);
    self::assertCount(1, $this->log);
    $this->clock->pass(1);
    $this->visit(self::ELSEWHERE);
    self::assertCount(2, $this->log);

    $this->clock->pass(900);
    $this->deltaQa->accept('GET site');
    $this->deltaQa->calls = [];
    $read = fn (): int => count(array_keys($this->deltaQa->calls, 'GET site', TRUE));
    $this->visit(self::ELSEWHERE);
    $this->clock->pass(119);
    $this->visit(self::ELSEWHERE);
    self::assertSame(1, $read());
    $this->clock->pass(1);
    $this->visit(self::ELSEWHERE);
    self::assertSame(2, $read());
  }

  /**
   * The site is no longer connected: said where updates are made.
   */
  public function testLostLink(): void {
    $this->deltaQa->removeSite();
    $this->clock->pass(120);
    $this->visit(self::ELSEWHERE);

    foreach (['/admin', '/admin/config', '/admin/modules', '/admin/appearance'] as $page) {
      $this->signsIn([...self::ADMINISTRATOR, 'access toolbar', 'administer themes']);
      $this->visit($page);
      $this->assertSession()->statusMessageContains('This site was removed from Delta-QA, so it is no longer checked. Choose "Connect to Delta-QA" to add it back.', 'warning');
      $this->assertSession()->elementExists('css', '[data-drupal-messages] a[href="' . self::PAGE . '"]');
      self::assertNull($this->toolbar());
    }
    $this->visit(self::ELSEWHERE);
    $this->assertSession()->statusMessageNotExists();
  }

  /**
   * On a copy of the site, nothing of the original: not its check, not its 1.
   */
  public function testCopyOfTheSite(): void {
    $this->twoPagesChanged();
    $this->visit(self::ELSEWHERE);
    $this->visit(self::ELSEWHERE);
    self::assertNotNull($this->toolbar());

    $this->at = 'https://staging.gooddeal.example';
    $this->visit(self::ELSEWHERE);
    $this->assertSession()->statusMessageNotExists();
    self::assertNull($this->toolbar());
    $this->visit('/admin/modules');
    $this->assertSession()->statusMessageContains('Nothing is checked at this address: this site is connected to Delta-QA at https://gooddeal.example/.', 'warning');

    $this->at = self::SITE;
    $this->visit(self::ELSEWHERE);
    $this->assertSession()->statusMessageContains(self::REVIEW, 'warning');
  }

}
