<?php

declare(strict_types=1);

namespace Drupal\Tests\delta_qa\Kernel;

use Behat\Mink\Driver\BrowserKitDriver;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Extension\ModuleInstallerInterface;
use Drupal\Core\Extension\ThemeInstallerInterface;
use Drupal\Core\Routing\NullRouteMatch;
use Drupal\Core\Update\UpdateHookRegistry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The page of a connected site, and what its script reads once it is shown.
 *
 * @group delta_qa
 */
#[Group('delta_qa')]
#[RunTestsInSeparateProcesses]
final class SettingsPageTest extends DeltaQaKernelTestBase {

  /**
   * A check under way: said, with neither link nor photo before a result.
   */
  public function testUnderWay(): void {
    $this->connect();

    self::assertSame([
      'state' => 'under_way',
      'autoVerify' => ['core' => TRUE, 'extensions' => TRUE, 'theme' => TRUE],
      'message' => 'Delta-QA is taking screenshots of your pages… It takes a few minutes, and you can leave this page.',
    ], $this->stateOfTheSite());
  }

  /**
   * Nothing changed: the date of the check, a link to it, the photo it names.
   */
  public function testNothingToReview(): void {
    $this->connected();

    $state = $this->stateOfTheSite();

    $date = $this->service('date.formatter', DateFormatterInterface::class)->format($this->clock->now()->getTimestamp());
    self::assertSame('nothing_to_review', $state['state']);
    self::assertSame("Nothing to review. The next check compares your pages again. Latest check: $date.", $state['message']);
    self::assertIsString($state['check']);
    self::assertSame(self::APP . '/comparisons/' . $state['check'] . '?' . self::CAMPAIGN . 'see-verification', $state['link']);
    self::assertSame('See the latest check', $state['linkLabel']);
    self::assertSame('The latest screenshot of your home page', $state['photoLabel']);
  }

  /**
   * Pages changed: how many wait for a review, and where to review them.
   */
  public function testToReview(): void {
    $this->connect();
    $this->deltaQa->checkFinishes(1);
    $one = $this->stateOfTheSite();
    self::assertSame('to_review', $one['state']);
    self::assertIsString($one['message']);
    self::assertStringStartsWith('1 page changed at the latest check and waits for your review. Latest check: ', $one['message']);
    self::assertSame('Review the changes', $one['linkLabel']);

    $this->press('Check now');
    $this->deltaQa->checkFinishes(2);
    $two = $this->stateOfTheSite()['message'];
    self::assertIsString($two);
    self::assertStringStartsWith('2 pages changed at the latest check and wait for your review. ', $two);
  }

  /**
   * After "Check now", the check under way shows, never the last result.
   */
  public function testCheckNow(): void {
    $this->connect();
    $this->deltaQa->checkFinishes(1);
    self::assertSame('to_review', $this->stateOfTheSite()['state']);

    $this->press('Check now');

    $this->assertSession()->statusMessageContains('Check started.', 'status');
    self::assertSame('under_way', $this->stateOfTheSite()['state']);
    $this->deltaQa->checkFinishes();
    self::assertSame('nothing_to_review', $this->stateOfTheSite()['state']);
  }

  /**
   * Nothing is checked during the maintenance: visitors only see its page.
   */
  public function testCheckNowInMaintenance(): void {
    $this->connected();
    $this->signsIn([...self::ADMINISTRATOR, 'access site in maintenance mode']);
    $this->drupalState()->set('system.maintenance_mode', TRUE);

    $this->press('Check now');

    self::assertSame([], $this->deltaQa->calls);
    $this->assertSession()->statusMessageContains('This site is in maintenance mode: Delta-QA would only see its maintenance page. First turn this mode off in Configuration > Development > Maintenance mode.', 'error');

    $this->drupalState()->set('system.maintenance_mode', FALSE);
    $this->press('Check now');
    $this->assertSession()->statusMessageContains('Check started.', 'status');
  }

  /**
   * Database updates that wait close no page: the person may check the site.
   */
  public function testCheckNowBeforeDatabaseUpdates(): void {
    $this->connected();
    $this->service('update.update_hook_registry', UpdateHookRegistry::class)->setInstalledVersion('delta_qa_test_token', 10000);

    $this->press('Check now');

    $this->assertSession()->statusMessageContains('Check started.', 'status');
    self::assertTrue($this->deltaQa->isChecking());
  }

  /**
   * The latest check failed: said with its reason, whatever came before.
   */
  public function testFailed(): void {
    $this->connected();
    $this->press('Check now');
    self::assertSame('under_way', $this->stateOfTheSite()['state']);
    $this->deltaQa->checkFails('SCAN_BOT_DETECTED');

    $state = $this->stateOfTheSite();

    $said = 'Delta-QA could not finish the latest check of your site. Your site refused Delta-QA (bot protection: captcha, Cloudflare, AWS…). Delta-QA does not bypass it: disable it for Delta-QA. Choose "Check now" to run it again.';
    self::assertSame(['failed', $said], [$state['state'], $state['message']]);
    self::assertSame(['Connected', 1, "$said Open the Delta-QA page"], $this->statusReport());
    self::assertSame(self::APP . '/sites?' . self::CAMPAIGN . 'see-failed-verification', $state['link']);
    self::assertArrayHasKey('check', $state, 'The latest photo stays');
  }

  /**
   * No check has finished and none is awaited: how to take the first photos.
   */
  public function testNeverChecked(): void {
    $this->connect();
    $this->drupalState()->delete('delta_qa.launch');

    $state = $this->stateOfTheSite();

    self::assertSame('never_checked', $state['state']);
    self::assertSame('This site has not been checked yet. Choose "Check now" to take its first screenshots.', $state['message']);
  }

  /**
   * The boxes are those Delta-QA keeps; saved, they are written there.
   */
  public function testBoxes(): void {
    $this->connected();
    $this->deltaQa->boxes['extensions'] = FALSE;
    self::assertSame(['core' => TRUE, 'extensions' => FALSE, 'theme' => TRUE], $this->stateOfTheSite()['autoVerify']);

    $this->page();
    $this->assertSession()->elementExists('css', 'fieldset[data-delta-qa-boxes][disabled] [data-delta-qa-box=theme]');
    $this->assertSession()->elementExists('css', '[data-delta-qa-save][disabled]');
    $this->scriptEnablesTheBoxes();
    $this->getSession()->getPage()->uncheckField('Theme');
    $this->getSession()->getPage()->pressButton('Save configuration');

    $this->assertSession()->statusMessageContains('The configuration options have been saved.', 'status');
    self::assertSame(['core' => TRUE, 'extensions' => TRUE, 'theme' => FALSE], $this->deltaQa->boxes);
  }

  /**
   * Software that gives no version: its updates cannot be seen, said by name.
   */
  public function testSoftwareWithoutVersion(): void {
    $this->connected();
    $this->page();
    $this->assertSession()->pageTextNotContains('give no version');

    $this->service('theme_installer', ThemeInstallerInterface::class)->install(['delta_qa_test_theme']);
    $this->config('system.theme')->set('default', 'delta_qa_test_theme')->save();
    $this->updated('delta_qa_test_theme', NULL, ['name' => 'GoodDeal theme'], 'theme');
    $this->updated('delta_qa_test_token', NULL);
    $this->page();
    $this->assertSession()->pageTextContains('Delta-QA does not see the updates of modules or themes whose files give no version: Token, GoodDeal theme. After you change one of them, choose "Check now".');

    $token = $this->fileOf('delta_qa_test_token');
    $this->files->remove($token);
    $this->page();
    $this->assertSession()->pageTextContains('whose files give no version: GoodDeal theme.');
    $this->files->halfWritten($token);
    $this->page();
    $this->assertSession()->pageTextContains('whose files give no version: GoodDeal theme.');

    $this->service('update.update_hook_registry', UpdateHookRegistry::class)->setInstalledVersion('delta_qa_test_token', 10000);
    $this->page();
    $this->assertSession()->pageTextNotContains('give no version');
  }

  /**
   * A gesture Delta-QA cannot take says why, and what to do.
   */
  public function testGestureRefused(): void {
    $this->connected();
    $this->deltaQa->refuse('POST verifications', 402, 'PLAN_LIMIT_REACHED', params: ['limit' => 'CHECKPOINTS']);
    $this->press('Check now');
    $this->assertSession()->statusMessageContains("This month's checkpoints are used up: checks resume on the 1st of next month, or as soon as you move to a higher plan.", 'error');
    $this->assertSession()->statusMessageNotContains('Check started.');

    $this->deltaQa->cut('PUT auto-verify');
    $this->page();
    $this->scriptEnablesTheBoxes();
    $this->getSession()->getPage()->pressButton('Save configuration');
    $this->assertSession()->statusMessageContains('Delta-QA could not be reached. Your site is not affected: try again in a few minutes.', 'error');
  }

  /**
   * The states that cannot be read.
   *
   * @return array<string, array{int, string, bool, string}>
   *   What Delta-QA answers, whether another connection helps, what is said.
   */
  public static function unread(): array {
    return [
      'restarting' => [
        503,
        'SERVER_STARTING',
        FALSE,
        'Delta-QA could not be reached. Your site is not affected: try again in a few minutes.',
      ],
      'the role of the person withdrawn' => [
        403,
        'FORBIDDEN',
        TRUE,
        "Delta-QA refuses this site's connection: the person who connected it may have left the workspace, or lost their role in it.",
      ],
    ];
  }

  /**
   * The state cannot be read: a sentence, and what to do.
   *
   * @dataProvider unread
   */
  #[DataProvider('unread')]
  public function testUnread(int $status, string $code, bool $connects, string $sentence): void {
    $this->connected();
    $this->deltaQa->refuse('GET site', $status, $code);

    self::assertSame([
      'message' => $sentence,
      'unlinked' => FALSE,
      'connects' => $connects,
      'linkLabel' => 'Connect to Delta-QA',
    ], $this->stateOfTheSite());

    $this->page();
    $this->visit($this->attributeOf('data-delta-qa-connect-address'));
    self::assertStringStartsWith(self::APP . '/api/oauth/authorize?', $this->getSession()->getCurrentUrl(), 'The script finds where to connect again');
  }

  /**
   * The site no longer connected: the page, loaded again, says why.
   */
  public function testUnlinked(): void {
    $this->connected();
    $this->deltaQa->removeSite();

    self::assertTrue($this->stateOfTheSite()['unlinked']);

    $this->assertPageSays('This site was removed from Delta-QA, so it is no longer checked. Choose "Connect to Delta-QA" to add it back.', 'warning');
    $this->connect();
    $this->assertPageSays('This site is connected to Delta-QA', 'status');
    $this->assertSession()->statusMessageNotExists('warning');
  }

  /**
   * When "Check now" meets the lost link, the page says it once.
   */
  public function testUnlinkedByGesture(): void {
    $this->connected();
    $this->page();
    $this->deltaQa->withdrawAccess();
    $this->clock->pass(3600);

    $this->getSession()->getPage()->pressButton('Check now');

    $this->assertSession()->statusMessageContains('Delta-QA no longer accepts this site\'s connection, so this site is no longer checked. This happens when its access is withdrawn in Delta-QA, or when a backup of the site is restored. Choose "Connect to Delta-QA" to check it again.', 'warning');
    $this->assertSession()->statusMessageNotExists('error');
    $this->assertSession()->elementExists('css', '[data-delta-qa-connect]');
  }

  /**
   * The photo comes through this admin, and the browser keeps it.
   */
  public function testPhoto(): void {
    $this->connected();
    $this->page();
    $photo = $this->attributeOf('data-delta-qa-photo');

    self::assertSame('photo of https://gooddeal.example/', $this->visit($photo . '&check=comparison-1'));
    $this->assertSession()->responseHeaderEquals('Content-Type', 'image/jpeg');
    $this->assertSession()->responseHeaderContains('Cache-Control', 'max-age=604800');
    $this->assertSession()->responseHeaderContains('Cache-Control', 'private');
    $this->assertSession()->responseHeaderEquals('X-Content-Type-Options', 'nosniff');
    $this->assertSession()->responseHeaderEquals('Content-Security-Policy', "sandbox; default-src 'none'");
  }

  /**
   * No photo: a sentence says why, and the browser does not keep it.
   */
  public function testNoPhoto(): void {
    $this->connect();
    $this->page();
    $photo = $this->attributeOf('data-delta-qa-photo');

    self::assertSame('No screenshot of your home page yet.', $this->visit($photo));
    $this->assertSession()->statusCodeEquals(404);
    $this->assertSession()->responseHeaderEquals('Content-Type', 'text/plain; charset=utf-8');
    $this->assertSession()->responseHeaderContains('Cache-Control', 'no-store');

    $this->deltaQa->cut('GET photo');
    self::assertSame('Delta-QA could not be reached. Your site is not affected: try again in a few minutes.', $this->visit($photo));
    $this->assertSession()->statusCodeEquals(502);
  }

  /**
   * The page shows at once: it asks nothing of Delta-QA while it loads.
   */
  public function testThePageAsksNothing(): void {
    $this->connected();

    $this->page();

    self::assertSame([], $this->deltaQa->calls);
    $this->assertSession()->pageTextContains('Reading the state of your site…');
  }

  /**
   * Without JavaScript nothing waits for ever: the page says what it needs.
   */
  public function testWithoutJavaScript(): void {
    $this->connected();
    $this->page();

    $this->assertSession()->elementTextEquals('css', 'noscript p', 'This page needs JavaScript to show the state of your site and to save your choices. Turn it on in your browser, then reload this page.');
    $this->assertSession()->elementExists('css', '[data-delta-qa-status].js-show');
  }

  /**
   * The script of the page finds every place it writes in.
   */
  public function testTheScriptFindsItsPlaces(): void {
    $script = (string) file_get_contents(dirname(__DIR__, 3) . '/js/delta_qa.admin.js');
    self::assertGreaterThan(6, preg_match_all('/\'(\[data-delta-qa-[\w-]+\]|\.delta-qa[\w-]+)\'/', $script, $places));
    preg_match_all('/dataset\.deltaQa(\w+)/', $script, $given);
    $attributes = array_map(static fn (string $name): string => '[data-delta-qa' . strtolower((string) preg_replace('/(?=[A-Z])/', '-', $name)) . ']', $given[1]);

    $places = array_diff(array_unique([...$places[1], ...$attributes]), ['[data-delta-qa-check]']);
    $page = $this->page();
    $this->connect();
    $found = [];
    foreach ([$page, $this->page()] as $html) {
      $document = new \DOMDocument();
      self::assertTrue($document->loadHTML($html, LIBXML_NOERROR));
      foreach ($places as $place) {
        $path = $place[0] === '[' ? '//*[@' . trim($place, '[]') . ']' : '//*[contains(@class, "' . substr($place, 1) . '")]';
        $nodes = (new \DOMXPath($document))->query($path);
        if ($nodes !== FALSE && $nodes->length > 0) {
          $found[] = $place;
        }
      }
    }
    self::assertSame([], array_values(array_diff($places, $found)));
  }

  /**
   * The help of the module says what it does, and where its page is.
   */
  public function testHelp(): void {
    $this->modules(static fn (ModuleInstallerInterface $installer): bool => $installer->install(['help']));
    $this->signsIn([...self::ADMINISTRATOR, 'access help pages']);

    $this->visit('/admin/help/delta_qa');

    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('After each update of Drupal, a module or your theme, Delta-QA takes screenshots of your main pages and shows you what changed.');
    $this->assertSession()->pageTextContains('On the Delta-QA page, choose "Connect to Delta-QA"');
    $this->assertSession()->linkByHrefExistsExact(self::PAGE);
    // The help block of Drupal asks each module, on each page.
    $modules = $this->service('module_handler', ModuleHandlerInterface::class);
    self::assertNull($modules->invoke('delta_qa', 'help', ['delta_qa.settings', new NullRouteMatch()]));
  }

  /**
   * A wrong address of Delta-QA in settings.php stops the module, not the site.
   */
  public function testWrongAddressOfDeltaQa(): void {
    $this->connected();
    $this->page();
    $status = $this->attributeOf('data-delta-qa-status');
    $this->setSetting('delta_qa_app_url', 'delta-qa.example.com');
    $sentence = 'Delta-QA does not check this site: the address of Delta-QA written in settings.php (delta_qa_app_url) is not a web address. Correct it, for example: https://delta-qa.example.com';

    $this->assertPageSays($sentence, 'error');
    $this->assertSession()->elementNotExists('css', '[data-delta-qa-status], [data-delta-qa-connect]');
    self::assertSame(404, $this->statusOf($status));
    self::assertSame(200, $this->statusOf('/admin/config'));
    $this->assertSession()->statusMessageContains($sentence, 'warning');
    $this->cron();
    self::assertSame([], $this->deltaQa->calls);
  }

  /**
   * Written with a slash at its end, the address of Delta-QA is the same one.
   */
  public function testAddressOfDeltaQaWithSlash(): void {
    $this->connected();
    $this->setSetting('delta_qa_app_url', self::APP . '/');

    $this->page();

    $this->assertSession()->linkByHrefExistsExact(self::APP . '/sites?' . self::CAMPAIGN . 'see-site');
  }

  /**
   * The person presses a button of the page.
   */
  private function press(string $button): void {
    $this->page();
    $this->getSession()->getPage()->pressButton($button);
  }

  /**
   * The status a page answers with.
   */
  private function statusOf(string $address): int {
    $this->visit($address);
    return $this->getSession()->getStatusCode();
  }

  /**
   * The script read how the boxes are, and enables them.
   */
  private function scriptEnablesTheBoxes(): void {
    $driver = $this->getSession()->getDriver();
    self::assertInstanceOf(BrowserKitDriver::class, $driver);
    foreach ($driver->getClient()->getCrawler()->filter('[data-delta-qa-boxes], [data-delta-qa-save]') as $element) {
      self::assertInstanceOf(\DOMElement::class, $element);
      $element->removeAttribute('disabled');
    }
  }

}
