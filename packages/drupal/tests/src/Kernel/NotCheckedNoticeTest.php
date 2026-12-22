<?php

declare(strict_types=1);

namespace Drupal\Tests\delta_qa\Kernel;

use Drupal\Core\Extension\ModuleInstallerInterface;
use Drupal\Core\Update\UpdateHookRegistry;
use Drupal\user\UserDataInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * What the admin says where updates are made, when the site is not checked.
 *
 * The first reason that holds and that the person has not hidden, until the
 * site is checked again.
 *
 * @group delta_qa
 */
#[Group('delta_qa')]
#[RunTestsInSeparateProcesses]
final class NotCheckedNoticeTest extends DeltaQaKernelTestBase {

  /**
   * A page where updates are made.
   */
  private const MODULES = '/admin/modules';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->connected();
  }

  /**
   * What the page says to this person.
   *
   * @return string
   *   Its text, without the heading; empty when it says nothing.
   */
  private function notice(string $page = self::MODULES): string {
    $this->visit($page);
    $this->assertSession()->statusCodeEquals(200);
    $message = $this->getSession()->getPage()->find('css', '[data-drupal-messages]')?->getText() ?? '';
    return (string) preg_replace('/^Warning message /', '', $message);
  }

  /**
   * The person chooses "Hide this message".
   *
   * @return string
   *   Where the person is sent back.
   */
  private function hides(string $page = self::MODULES): string {
    $this->notice($page);
    $hide = $this->getSession()->getPage()->findLink('Hide this message')?->getAttribute('href');
    self::assertNotNull($hide);
    return $this->sentTo($hide);
  }

  /**
   * The latest check fails, and the admin reads it.
   */
  private function theLatestCheckFails(string $code): void {
    $this->deltaQa->checkFails($code);
    $this->stateOfTheSite();
  }

  /**
   * An update ended, and cron told it.
   */
  private function told(string $version = '8.x-1.18'): void {
    $this->updated('delta_qa_test_token', $version);
    $this->cron();
  }

  /**
   * What keeps the site from being checked.
   *
   * @return array<string, array{string, string}>
   *   What happens, and what the admin says of it.
   */
  public static function reasons(): array {
    $refused = 'Delta-QA did not check your site after Token 8.x-1.17 → 8.x-1.18. %s The next check will show what changed.';
    $waiting = 'Delta-QA has not checked your site after Token 8.x-1.17 → 8.x-1.18 yet. %s %s';
    return [
      'an update refused' => [
        'refused',
        sprintf($refused, "This month's checkpoints are used up: checks resume on the 1st of next month, or as soon as you move to a higher plan."),
      ],
      'the site suspended or archived there' => [
        'suspended',
        sprintf($refused, 'This site is suspended or archived in Delta-QA: reactivate or restore it there first.'),
      ],
      'the latest check failed' => [
        'failed',
        'Delta-QA could not finish the latest check of your site. Your site was unreachable: network, DNS, certificate, or a redirect that never ends. Choose "Check now" to run it again.',
      ],
      'out of reach for two hours' => [
        'out of reach',
        sprintf($waiting, 'Delta-QA could not be reached.', 'The module tries again by itself.'),
      ],
      'the access refused' => [
        'forbidden',
        sprintf($waiting, "Delta-QA refuses this site's connection: the person who connected it may have left the workspace, or lost their role in it.", 'On the Delta-QA page, choose "Connect with another account".'),
      ],
      'an update that does not end' => [
        'under way',
        'This site is in maintenance mode, or has database updates to run: its latest updates will be checked once that is done.',
      ],
      'cron at another address' => [
        'cron elsewhere',
        'The last cron run used the address http://default, not the one of this site: updates are not reported to Delta-QA from there. Run cron at https://gooddeal.example. With Drush, add --uri=https://gooddeal.example.',
      ],
      'cron stopped' => [
        'cron late',
        'Cron has not run recently on this site: Delta-QA does not know about its latest updates, and has not checked them. Look at Configuration > System > Cron, or ask your host to run cron at least once an hour. Meanwhile, choose "Check now" after each update.',
      ],
    ];
  }

  /**
   * One reason, where to act, and how to hide it.
   *
   * @dataProvider reasons
   */
  #[DataProvider('reasons')]
  public function testNotChecked(string $happens, string $sentence): void {
    self::assertSame('', $this->notice());

    switch ($happens) {
      case 'refused':
        $this->deltaQa->refuse('POST updates', 402, 'PLAN_LIMIT_REACHED', params: ['limit' => 'CHECKPOINTS']);
        $this->told();
        break;

      case 'suspended':
        $this->deltaQa->suspends();
        $this->told();
        break;

      case 'failed':
        $this->theLatestCheckFails('SCAN_NETWORK_ERROR');
        break;

      case 'out of reach':
        $this->deltaQa->cut('GET site');
        $this->told();
        self::assertSame('', $this->notice(), 'Told again within minutes: nothing to say yet');
        $this->clock->pass(7200);
        break;

      case 'forbidden':
        $this->deltaQa->refuse('GET site', 403, 'FORBIDDEN');
        $this->told();
        break;

      case 'under way':
        $this->databaseWaits();
        $this->clock->pass(3600);
        $this->cron();
        $this->clock->pass(3599);
        self::assertSame('', $this->notice(), 'It may end by itself: nothing to say yet');
        $this->clock->pass(1);
        break;

      case 'cron elsewhere':
        $this->cron('http://default');
        break;

      case 'cron late':
        $this->drupalState()->set('system.cron_last', $this->clock->now()->getTimestamp() - 172801);
        break;
    }

    self::assertSame("$sentence Open the Delta-QA page | Hide this message", $this->notice());
    $this->assertSession()->elementAttributeContains('css', '[data-drupal-messages] a', 'href', self::PAGE);
    self::assertSame(self::SITE . self::MODULES, $this->hides());
    self::assertSame('', $this->notice());
  }

  /**
   * What ends the connection of the site.
   *
   * @return array<string, array{string, non-empty-string}>
   *   What happens, and how the sentence of the admin starts.
   */
  public static function endsOfTheLink(): array {
    return [
      'the site removed in Delta-QA' => ['removed', 'This site was removed from Delta-QA, so it is no longer checked.'],
      'its access withdrawn' => [
        'withdrawn',
        "Delta-QA no longer accepts this site's connection, so this site is no longer checked. This happens when its access is withdrawn in Delta-QA, or when a backup of the site is restored.",
      ],
      'the key of the site changed' => [
        'key changed',
        'This site needs to connect to Delta-QA again: its connection is locked with the secret key of the site (hash_salt in settings.php), and this key changed.',
      ],
      'a copy at another address' => [
        'copy',
        'Nothing is checked at this address: this site is connected to Delta-QA at https://gooddeal.example/.',
      ],
    ];
  }

  /**
   * The link lost: said, with where to connect the site again.
   *
   * @param string $happens
   *   What ends it.
   * @param non-empty-string $sentence
   *   How the sentence of the admin starts.
   *
   * @dataProvider endsOfTheLink
   */
  #[DataProvider('endsOfTheLink')]
  public function testLinkLost(string $happens, string $sentence): void {
    switch ($happens) {
      case 'removed':
        $this->deltaQa->removeSite();
        break;

      case 'withdrawn':
        $this->deltaQa->withdrawAccess();
        $this->clock->pass(3600);
        break;

      case 'key changed':
        $this->setSetting('hash_salt', 'another-salt');
        break;

      case 'copy':
        $this->at = 'https://staging.gooddeal.example';
        break;
    }
    // Read again once a page of the admin is sent.
    $this->clock->pass(120);
    $this->notice();

    self::assertStringStartsWith($sentence, $this->notice());
    $this->assertSession()->elementTextEquals('css', '[data-drupal-messages] a[href="' . self::PAGE . '"]', 'Connect to Delta-QA');

    $this->hides();
    self::assertSame('', $this->notice());
    $this->connect();
    self::assertSame('', $this->notice(), 'Connected again');
  }

  /**
   * Said on each page where a site is updated, and nowhere else.
   */
  public function testWhereUpdatesAreMade(): void {
    $this->modules(static fn (ModuleInstallerInterface $installer): bool => $installer->install(['update']));
    // The page of the updates asks drupal.org, that no test reaches.
    $this->config('update.settings')->set('fetch.url', 'http://localhost:1')->save();
    $this->setSetting('allow_authorize_operations', TRUE);
    $this->signsIn([...self::ADMINISTRATOR, 'administer themes', 'administer software updates']);
    $this->theLatestCheckFails('SCAN_NAVIGATION_TIMEOUT');

    $pages = ['/admin', '/admin/config', self::MODULES, '/admin/appearance', '/admin/reports/updates'];
    if (version_compare(\Drupal::VERSION, '11', '<')) {
      // Drupal 10 updates modules and themes from its pages, later ones do not.
      array_push($pages, '/admin/reports/updates/update', '/admin/modules/update', '/admin/appearance/update');
    }
    foreach ($pages as $page) {
      self::assertStringContainsString('A page of your site took too long to respond.', $this->notice($page), $page);
    }
    foreach (['/admin/config/system/site-information', self::PAGE] as $page) {
      $this->visit($page);
      $this->assertSession()->linkNotExists('Hide this message');
    }
  }

  /**
   * It leaves by itself once the site is checked again.
   */
  public function testCheckedAgain(): void {
    $this->theLatestCheckFails('SCAN_NAVIGATION_TIMEOUT');
    self::assertNotSame('', $this->notice());

    $this->page();
    $this->getSession()->getPage()->pressButton('Check now');

    self::assertSame('', $this->notice());
  }

  /**
   * Hidden by a person, who is back where they were: another still sees it.
   */
  public function testHiddenByOnePerson(): void {
    $first = $this->signsIn([...self::ADMINISTRATOR, 'administer themes']);
    $this->theLatestCheckFails('SCAN_NAVIGATION_TIMEOUT');

    self::assertSame(self::SITE . '/admin/appearance?page=1', $this->hides('/admin/appearance?page=1'));

    self::assertSame('', $this->notice());
    $this->signsIn(self::ADMINISTRATOR);
    self::assertNotSame('', $this->notice());
    $this->hides();
    self::assertSame('', $this->notice());
    $this->setCurrentUser($first);
    self::assertSame('', $this->notice());
  }

  /**
   * Hidden, the same reason stays so, whatever the update; another is said.
   */
  public function testHiddenUntilAnotherReason(): void {
    $this->deltaQa->refuse('POST updates', 402, 'PLAN_LIMIT_REACHED', params: ['limit' => 'CHECKPOINTS']);
    $this->told();
    $this->hides();
    $this->told('8.x-1.19');
    self::assertSame('', $this->notice());

    $this->deltaQa->refuse('POST updates', 409, 'SITE_WITHOUT_PAGE');
    $this->told('8.x-1.20');
    self::assertStringContainsString('This site has no page to check', $this->notice());

    $this->hides();
    $this->deltaQa->removeSite();
    $this->stateOfTheSite();
    self::assertStringContainsString('This site was removed from Delta-QA', $this->notice());
  }

  /**
   * Two reasons that hold together.
   *
   * @return array<string, array{string, string, string}>
   *   What happens, what happens next, and what the admin says of it.
   */
  public static function whatComesNext(): array {
    $access = "Delta-QA refuses this site's connection";
    $cron = 'Cron has not run recently on this site';
    return [
      'an update refused, then the access' => ['refused', 'forbidden', $access],
      'an update refused, then cron stopped' => ['refused', 'cron late', $cron],
      'a check that fails, then for another reason' => ['failed', 'blocked', 'Your site refused Delta-QA'],
      'a check that fails, then the access refused' => ['failed', 'forbidden', $access],
      'a check that fails, then cron stopped' => ['failed', 'cron late', $cron],
      'out of reach, then the access refused' => ['out of reach', 'forbidden', $access],
      'out of reach, then cron stopped' => ['out of reach', 'cron late', $cron],
      'an update that does not end, then cron stopped' => ['under way', 'cron late', $cron],
      'cron at another address, then stopped' => ['cron elsewhere', 'cron late', $cron],
    ];
  }

  /**
   * The first hidden, the second is said, though the first still holds.
   *
   * @dataProvider whatComesNext
   */
  #[DataProvider('whatComesNext')]
  public function testHiddenThenAnotherKind(string $what, string $next, string $sentence): void {
    $this->happens($what, '8.x-1.18');
    $this->hides();
    self::assertSame('', $this->notice());

    $this->happens($next, '8.x-1.19');
    self::assertStringContainsString($sentence, $this->notice());

    $this->hides();
    self::assertSame('', $this->notice());
  }

  /**
   * Two reasons, none hidden: the one that says more of the site is first.
   */
  public function testOneReasonAtOnce(): void {
    $this->happens('refused', '8.x-1.18');
    $this->happens('cron late', '8.x-1.19');

    self::assertStringContainsString('Delta-QA did not check your site after', $this->notice());
    self::assertStringNotContainsString('Cron has not run recently', $this->notice());
  }

  /**
   * Cron elsewhere, wherever it is: one reason, hidden once.
   */
  public function testHiddenWhereverCronRuns(): void {
    $this->happens('cron elsewhere', '8.x-1.18');
    $this->hides();

    foreach (['http://localhost', 'http://default'] as $address) {
      $this->cron($address);
      self::assertSame('', $this->notice());
    }

    $this->setSetting('delta_qa_app_url', '');
    $this->cron('http://default');
    $this->setSetting('delta_qa_app_url', self::APP);
    self::assertSame('', $this->notice(), 'What stops the module there is no other reason');
  }

  /**
   * A copy, where its message is hidden, says nothing of the original.
   *
   * Connected, then moved in its turn, it says it again.
   */
  public function testHiddenOnCopy(): void {
    $this->happens('refused', '8.x-1.18');
    $this->at = 'https://staging.gooddeal.example';
    $this->hides();
    self::assertSame('', $this->notice());
    $this->at = 'https://old.gooddeal.example';
    self::assertStringContainsString('Nothing is checked at this address', $this->notice(), 'Another copy');
    $this->at = 'https://staging.gooddeal.example';

    $this->connect();
    $this->at = 'https://preview.gooddeal.example';

    self::assertStringContainsString('Nothing is checked at this address: this site is connected to Delta-QA at https://staging.gooddeal.example/.', $this->notice());
  }

  /**
   * What was noted in the future, before the clock was put back, is too old.
   */
  public function testClockPutBack(): void {
    $this->cron();
    $this->clock->pass(-10 * 86400);

    self::assertStringContainsString('Cron has not run recently on this site', $this->notice());
  }

  /**
   * An update seen before the clock was put back is late from then on.
   */
  public function testUpdateSeenInTheFuture(): void {
    $this->databaseWaits();
    $this->clock->pass(-10 * 86400);
    $this->cron();
    self::assertSame('', $this->notice());

    $this->clock->pass(7200);
    self::assertStringContainsString('has database updates to run', $this->notice());
  }

  /**
   * An update that ends is no longer said, before cron looks again.
   */
  public function testLateUpdateThatEnds(): void {
    $this->happens('under way', '8.x-1.18');
    self::assertNotSame('', $this->notice());

    $this->databaseIsUpToDate();

    self::assertSame('', $this->notice());
  }

  /**
   * What keeps the site from being checked, is solved, then comes back.
   *
   * @return array<string, array{string}>
   *   What happens.
   */
  public static function whatComesBack(): array {
    return [
      'an update that does not end' => ['under way'],
      'a check that fails' => ['failed'],
      'an update refused' => ['refused'],
      'Delta-QA out of reach' => ['out of reach'],
      'cron at another address' => ['cron elsewhere'],
      'cron with other settings' => ['cron without address'],
      'cron stopped' => ['cron late'],
      'the site removed in Delta-QA' => ['removed'],
    ];
  }

  /**
   * Hidden, solved, then back: said again, though no one looked meanwhile.
   *
   * @dataProvider whatComesBack
   */
  #[DataProvider('whatComesBack')]
  public function testHiddenThenBack(string $what): void {
    $this->happens($what, '8.x-1.18');
    $this->hides();
    self::assertSame('', $this->notice());

    $this->isSolved($what);
    $this->happens($what, '8.x-1.19');

    self::assertNotSame('', $this->notice());
  }

  /**
   * What stops the module has no date: known until the module works again.
   */
  public function testHiddenUntilTheModuleWorksAgain(): void {
    $this->setSetting('delta_qa_app_url', 'delta-qa.example.com');
    $this->hides();
    self::assertSame('', $this->notice());

    $this->setSetting('delta_qa_app_url', self::APP);
    self::assertSame('', $this->notice());
    $this->setSetting('delta_qa_app_url', 'delta-qa.example.com');

    self::assertStringContainsString('(delta_qa_app_url) is not a web address', $this->notice());
  }

  /**
   * Hidden at one address of the site, whatever is hidden at another.
   */
  public function testHiddenAtTwoAddresses(): void {
    $this->happens('refused', '8.x-1.18');
    $addresses = ['https://admin.gooddeal.example', self::SITE];
    foreach ($addresses as $this->at) {
      $this->hides();
    }

    foreach ($addresses as $this->at) {
      self::assertSame('', $this->notice());
    }
  }

  /**
   * What a person hides is never kept without end: the latest twenty.
   */
  public function testHiddenManyTimes(): void {
    foreach (range(1, 21) as $time) {
      $this->isSolved('failed');
      $this->cron();
      $this->happens('failed', '');
      $this->hides();
      self::assertSame('', $this->notice(), "Hidden for the time number $time");
    }

    self::assertCount(20, $this->hidden());
  }

  /**
   * What is kept of the reasons this person has hidden.
   *
   * @return array<array-key, mixed>
   *   Their names.
   */
  private function hidden(): array {
    $kept = $this->service('user.data', UserDataInterface::class)->get('delta_qa', (int) \Drupal::currentUser()->id());
    self::assertIsArray($kept);
    self::assertCount(1, $kept);
    $hidden = reset($kept);
    self::assertIsArray($hidden);
    return $hidden;
  }

  /**
   * The database updates of a module wait, and cron sees it.
   */
  private function databaseWaits(): void {
    $this->service('update.update_hook_registry', UpdateHookRegistry::class)->setInstalledVersion('delta_qa_test_token', 10000);
    $this->cron();
  }

  /**
   * Something keeps the site from being checked.
   *
   * @param string $what
   *   One of {@see whatComesNext()} or {@see whatComesBack()}.
   * @param string $version
   *   The version an update brings, when it takes one.
   */
  private function happens(string $what, string $version): void {
    switch ($what) {
      case 'failed':
        $this->theLatestCheckFails('SCAN_NAVIGATION_TIMEOUT');
        break;

      case 'blocked':
        $this->theLatestCheckFails('SCAN_BOT_DETECTED');
        break;

      case 'refused':
        $this->deltaQa->refuse('POST updates', 402, 'PLAN_LIMIT_REACHED', params: ['limit' => 'CHECKPOINTS']);
        $this->told($version);
        break;

      case 'out of reach':
        $this->deltaQa->cut('GET site');
        $this->told($version);
        $this->clock->pass(7200);
        break;

      case 'forbidden':
        $this->deltaQa->refuse('GET site', 403, 'FORBIDDEN');
        $this->told($version);
        break;

      case 'under way':
        $this->databaseWaits();
        $this->clock->pass(7200);
        break;

      case 'cron elsewhere':
        // Cron ran at the address of the site until now, too long ago.
        $this->cron();
        $this->clock->pass(172801);
        $this->cron('http://default');
        break;

      case 'cron without address':
        $this->cron();
        $this->clock->pass(172801);
        $this->setSetting('delta_qa_app_url', '');
        $this->cron();
        $this->setSetting('delta_qa_app_url', self::APP);
        break;

      case 'cron late':
        $this->clock->pass(172801);
        break;

      case 'removed':
        $this->deltaQa->removeSite();
        $this->cron();
        break;
    }
  }

  /**
   * What kept the site from being checked is over: no page says it was.
   */
  private function isSolved(string $what): void {
    switch ($what) {
      case 'failed':
        $this->deltaQa->checkFinishes();
        $this->stateOfTheSite();
        break;

      case 'refused':
        $this->deltaQa->accept('POST updates');
        $this->page();
        $this->getSession()->getPage()->pressButton('Check now');
        break;

      case 'out of reach':
        $this->deltaQa->accept('GET site');
        $this->clock->pass(3600);
        $this->cron();
        break;

      case 'under way':
        $this->databaseIsUpToDate();
        $this->cron();
        break;

      case 'cron late':
        $this->cron();
        break;

      case 'removed':
        $this->connect();
        break;
    }
    // The next time, another day.
    $this->clock->pass(86400);
  }

  /**
   * A site never connected is told nothing of its cron.
   */
  public function testNeverConnected(): void {
    $this->drupalState()->deleteMultiple(array_keys($this->kept()));

    $this->cron('http://default');
    $this->drupalState()->set('system.cron_last', 0);

    self::assertSame('', $this->notice());
  }

  /**
   * Only who manages the site hides it, from the message itself.
   */
  public function testHiddenFromTheMessageOnly(): void {
    $this->theLatestCheckFails('SCAN_NAVIGATION_TIMEOUT');
    $this->visit(self::PAGE . '/hide-notice?reason=failed%20SCAN_NAVIGATION_TIMEOUT');
    $this->assertSession()->statusCodeEquals(403);
    $this->notice();
    $hide = (string) $this->getSession()->getPage()->findLink('Hide this message')?->getAttribute('href');

    $this->signsIn(['access administration pages', 'administer modules']);
    self::assertSame('', $this->notice());
    $this->visit($hide);
    $this->assertSession()->statusCodeEquals(403);
  }

  /**
   * Chosen twice, from two windows, a reason is hidden once.
   *
   * One that does not hold is not kept: an address may name anything.
   */
  public function testHiddenTwice(): void {
    $this->theLatestCheckFails('SCAN_NAVIGATION_TIMEOUT');
    $this->notice();
    $hide = (string) $this->getSession()->getPage()->findLink('Hide this message')?->getAttribute('href');

    $this->sentTo(str_replace('SCAN_NAVIGATION_TIMEOUT', 'ANYTHING', $hide));
    self::assertNotSame('', $this->notice());
    self::assertSame([], $this->service('user.data', UserDataInterface::class)->get('delta_qa'), 'A page that hides nothing writes nothing');

    $this->sentTo($hide);
    $this->sentTo($hide);
    self::assertCount(1, $this->hidden());
  }

  /**
   * What a person hid leaves with the module.
   */
  public function testForgottenWithTheModule(): void {
    $this->theLatestCheckFails('SCAN_NAVIGATION_TIMEOUT');
    $this->hides();
    $data = $this->service('user.data', UserDataInterface::class);
    self::assertCount(1, (array) $data->get('delta_qa'));

    $this->modules(static fn (ModuleInstallerInterface $installer): bool => $installer->uninstall(['delta_qa']));

    self::assertSame([], $this->service('user.data', UserDataInterface::class)->get('delta_qa'));
  }

}
