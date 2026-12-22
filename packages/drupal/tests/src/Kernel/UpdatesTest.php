<?php

declare(strict_types=1);

namespace Drupal\Tests\delta_qa\Kernel;

use Drupal\automatic_updates\ConsoleUpdateSandboxManager;
use Drupal\automatic_updates\ConsoleUpdateStage;
use Drupal\Core\CronInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Extension\ModuleInstallerInterface;
use Drupal\Core\Extension\ThemeInstallerInterface;
use Drupal\Core\KeyValueStore\KeyValueFactoryInterface;
use Drupal\Core\Site\Settings;
use Drupal\Core\Update\UpdateHookRegistry;
use Drupal\delta_qa\AutomaticUpdates;
use Drupal\delta_qa\CronRuns;
use Drupal\delta_qa\EventSubscriber\AutomaticUpdateSubscriber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * The updates of the site, whatever makes them: each is told once, from cron.
 *
 * @group delta_qa
 */
#[Group('delta_qa')]
#[RunTestsInSeparateProcesses]
final class UpdatesTest extends DeltaQaKernelTestBase {

  private const TOKEN_18 = ['name' => 'Token', 'from' => '8.x-1.17', 'to' => '8.x-1.18'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->connected();
  }

  /**
   * An update, as Delta-QA receives it.
   *
   * @param string $kind
   *   What moved.
   * @param bool $automatic
   *   Whether no person made it.
   * @param array{name: string, from: string, to: string} ...$items
   *   Each piece of software.
   *
   * @return array{kind: string, automatic: bool, items: array<array-key, array{name: string, from: string, to: string}>}
   *   The body of the call.
   */
  private static function update(string $kind, bool $automatic, array ...$items): array {
    return ['kind' => $kind, 'automatic' => $automatic, 'items' => $items];
  }

  /**
   * The version of Drupal Delta-QA was told last: the site has left it since.
   */
  private function drupalWasAt(string $version): void {
    $told = $this->drupalState()->get('delta_qa.told');
    self::assertIsArray($told);
    $told['CORE'] = ['drupal' => $version];
    $this->drupalState()->set('delta_qa.told', $told);
  }

  /**
   * An update made with Composer: told at the next cron, once.
   */
  public function testByComposer(): void {
    $this->updated('delta_qa_test_token', '8.x-1.18');
    $this->visit('/admin/config');
    self::assertSame([], $this->deltaQa->updates, 'No page of the admin tells it');

    $this->cron();

    self::assertSame([self::update('EXTENSION', FALSE, self::TOKEN_18)], $this->deltaQa->updates);
    self::assertTrue($this->deltaQa->isChecking());
    $this->clock->pass(10800);
    $this->cron();
    self::assertCount(1, $this->deltaQa->updates);
  }

  /**
   * Drupal, its modules and the theme of its pages: one call, and one check.
   */
  public function testTogether(): void {
    $this->service('theme_installer', ThemeInstallerInterface::class)->install(['delta_qa_test_theme']);
    $this->config('system.theme')->set('default', 'delta_qa_test_theme')->save();
    $this->updated('delta_qa_test_theme', '5.0.1', ['name' => 'Gin'], 'theme');
    $this->updated('system', '10.3.0', ['name' => 'System']);
    $this->cron();
    self::assertSame([], $this->deltaQa->updates, 'A theme installed is no update');

    $this->drupalWasAt('10.3.0');
    $this->updated('system', \Drupal::VERSION, ['name' => 'System']);
    $this->updated('delta_qa_test_token', '8.x-1.18');
    $this->updated('delta_qa_test_theme', '5.0.2', ['name' => 'Gin'], 'theme');
    $this->cron();

    self::assertSame([
      self::update(
        'CORE',
        FALSE,
        ['name' => 'Drupal', 'from' => '10.3.0', 'to' => \Drupal::VERSION],
        self::TOKEN_18,
        ['name' => 'Gin', 'from' => '5.0.1', 'to' => '5.0.2'],
      ),
    ], $this->deltaQa->updates);
    self::assertSame(2, $this->deltaQa->checks, 'The first check, and the one of these updates');
  }

  /**
   * The theme of the admin changes no page a visitor sees, unless it is theirs.
   */
  public function testThemeOfTheAdmin(): void {
    $gin = fn (string $version) => $this->updated('delta_qa_test_theme', $version, ['name' => 'Gin'], 'theme');
    $this->service('theme_installer', ThemeInstallerInterface::class)->install(['delta_qa_test_theme']);
    $this->config('system.theme')->set('admin', 'delta_qa_test_theme')->save();
    $gin('5.0.1');
    $this->cron();
    $gin('5.0.2');
    $this->cron();
    self::assertSame([], $this->deltaQa->updates);

    $this->config('system.theme')->set('default', 'delta_qa_test_theme')->save();
    $this->cron();
    $gin('5.0.3');
    $this->cron();

    self::assertSame([self::update('THEME', FALSE, ['name' => 'Gin', 'from' => '5.0.2', 'to' => '5.0.3'])], $this->deltaQa->updates);
  }

  /**
   * The two modules of a project of GoodDeal are at this version.
   */
  private function shopIsAt(string $version, string $project): void {
    foreach (['delta_qa_test_cart' => 'Cart', 'delta_qa_test_shop' => 'Shop'] as $module => $name) {
      $this->updated($module, $version, ['name' => $name, 'project' => $project]);
    }
  }

  /**
   * The modules of one project are updated together: one name, once.
   */
  public function testOneProject(): void {
    $shop = ['delta_qa_test_cart', 'delta_qa_test_shop'];
    $this->modules(static fn (ModuleInstallerInterface $installer): bool => $installer->install($shop));
    $this->shopIsAt('2.40.0', 'delta_qa_test_shop');
    $this->cron();
    self::assertSame([], $this->deltaQa->updates, 'A module installed is no update');

    $this->shopIsAt('2.41.0', 'delta_qa_test_shop');
    $this->cron();

    self::assertSame([self::update('EXTENSION', FALSE, ['name' => 'Shop', 'from' => '2.40.0', 'to' => '2.41.0'])], $this->deltaQa->updates);
  }

  /**
   * Without its main module, a project always goes by the same one.
   *
   * Even when an update changes which one Drupal runs first.
   */
  public function testProjectWithoutItsMainModule(): void {
    $shop = ['delta_qa_test_cart', 'delta_qa_test_shop'];
    $this->modules(static fn (ModuleInstallerInterface $installer): bool => $installer->install($shop));
    $this->shopIsAt('2.40.0', 'gooddeal_store');
    $this->cron();

    $modules = $this->service('module_handler', ModuleHandlerInterface::class);
    $modules->setModuleList(array_reverse($modules->getModuleList()));
    $this->shopIsAt('2.41.0', 'gooddeal_store');
    $this->cron();

    self::assertSame([self::update('EXTENSION', FALSE, ['name' => 'Cart', 'from' => '2.40.0', 'to' => '2.41.0'])], $this->deltaQa->updates);
  }

  /**
   * What applies the updates no person asked for, in each release.
   *
   * @return array<string, array{string, class-string}>
   *   The property of the event that holds it, and its class.
   */
  public static function unattended(): array {
    return [
      'Automatic Updates 4' => ['sandboxManager', ConsoleUpdateSandboxManager::class],
      'Automatic Updates 3' => ['stage', ConsoleUpdateStage::class],
    ];
  }

  /**
   * The Automatic Updates module updates Drupal by itself: told as automatic.
   *
   * @param string $property
   *   The property of the event of Package Manager.
   * @param class-string $class
   *   The class of what it holds.
   *
   * @dataProvider unattended
   */
  #[DataProvider('unattended')]
  public function testAutomatic(string $property, string $class): void {
    require_once __DIR__ . '/../../stubs/ConsoleUpdateSandboxManager.php';
    require_once __DIR__ . '/../../stubs/ConsoleUpdateStage.php';
    $this->drupalWasAt('10.3.0');
    $this->applied((object) [$property => new $class()]);
    $this->updated('delta_qa_test_token', '8.x-1.18');

    $this->cron();

    self::assertSame([
      self::update('CORE', TRUE, ['name' => 'Drupal', 'from' => '10.3.0', 'to' => \Drupal::VERSION], self::TOKEN_18),
    ], $this->deltaQa->updates);
    self::assertCount(0, $this->log);
  }

  /**
   * Taken back by a person, a version is no longer the one Drupal installed.
   */
  public function testTakenBackByPerson(): void {
    require_once __DIR__ . '/../../stubs/ConsoleUpdateSandboxManager.php';
    $this->files->drupal("<?php\n\nclass Drupal {\n\n  const VERSION = '99.0.1';\n\n}\n");
    $this->applied((object) ['sandboxManager' => new ConsoleUpdateSandboxManager()]);
    $noted = fn (): mixed => $this->drupalState()->get(AutomaticUpdates::KEY);
    $this->cron();
    self::assertSame('99.0.1', $noted(), 'Looked at before the site runs it');

    $this->files->drupal("<?php\n\nclass Drupal {\n\n  const VERSION = '" . \Drupal::VERSION . "';\n\n}\n");
    $this->drupalWasAt('10.3.0');
    $this->cron();

    self::assertSame([self::update('CORE', FALSE, ['name' => 'Drupal', 'from' => '10.3.0', 'to' => \Drupal::VERSION])], $this->deltaQa->updates);
    self::assertNull($noted());
  }

  /**
   * An update a person applies in the admin with Package Manager is not one.
   */
  public function testAppliedByPerson(): void {
    $this->drupalWasAt('10.3.0');
    $this->applied((object) ['sandboxManager' => new \stdClass()]);

    $this->cron();

    self::assertSame([self::update('CORE', FALSE, ['name' => 'Drupal', 'from' => '10.3.0', 'to' => \Drupal::VERSION])], $this->deltaQa->updates);
  }

  /**
   * A Package Manager that says it otherwise: the log says it, nothing breaks.
   */
  public function testUnknownPackageManager(): void {
    $this->applied(new \stdClass());

    self::assertSame(['Package Manager applied an update without saying what asked for it: Delta-QA is told a person did.'], $this->log->getArrayCopy());
  }

  /**
   * Package Manager put the new files in place.
   */
  private function applied(object $event): void {
    $this->service('event_dispatcher', EventDispatcherInterface::class)->dispatch($event, AutomaticUpdateSubscriber::POST_APPLY);
  }

  /**
   * An update is told once it is over: the site open, its database updated.
   */
  public function testWhileAnUpdateRuns(): void {
    $this->updated('delta_qa_test_token', '8.x-1.18');
    $updates = $this->service('update.update_hook_registry', UpdateHookRegistry::class);
    $said = 'This site is in maintenance mode, or has database updates to run: its latest updates will be checked once that is done.';

    $this->drupalState()->set('system.maintenance_mode', TRUE);
    $this->cron();
    $this->signsIn([...self::ADMINISTRATOR, 'access site in maintenance mode']);
    $this->assertPageSays($said, 'warning');
    self::assertSame(['Connected', 1, "$said Open the Delta-QA page"], $this->statusReport());

    $updates->setInstalledVersion('delta_qa_test_token', 10000);
    $this->drupalState()->set('system.maintenance_mode', FALSE);
    $this->cron();
    $this->assertPageSays($said, 'warning');

    $updates->setInstalledVersion('delta_qa_test_token', 10001);
    \Drupal::keyValue('post_update')->set('existing_updates', []);
    $this->cron();
    self::assertSame([], $this->deltaQa->updates);

    $this->databaseIsUpToDate();
    $this->cron();
    self::assertSame([self::update('EXTENSION', FALSE, self::TOKEN_18)], $this->deltaQa->updates);
    self::assertSame(['Connected', 0, ''], $this->statusReport());
  }

  /**
   * Every database update the files of a module bring is waited for.
   */
  public function testDatabaseUpdatesOfTheFiles(): void {
    $this->enableModules(['delta_qa_test_shop']);
    $this->service('update.update_hook_registry', UpdateHookRegistry::class)->setInstalledVersion('delta_qa_test_shop', 10001);
    $this->updated('delta_qa_test_token', '8.x-1.18');

    $this->cron();
    self::assertSame([], $this->deltaQa->updates, 'The second of the two has not run');

    $this->databaseIsUpToDate();
    $this->cron();
    self::assertCount(1, $this->deltaQa->updates);
  }

  /**
   * Looked at while an update replaces its files, a module is not lost.
   */
  public function testFilesMissing(): void {
    $this->files->remove($this->fileOf('delta_qa_test_token'));
    $this->files->drupal('<?php');
    $this->cron();
    $this->files->remove('core/lib/Drupal.php');
    $this->cron();
    self::assertSame([], $this->deltaQa->updates);

    $this->files->extension($this->fileOf('delta_qa_test_token'), ['name' => 'Token', 'version' => '8.x-1.18']);
    $this->cron();

    self::assertSame([self::update('EXTENSION', FALSE, self::TOKEN_18)], $this->deltaQa->updates);
  }

  /**
   * The files of Drupal replaced under this very process: told by the next one.
   */
  public function testDrupalReplacedMeanwhile(): void {
    $this->files->drupal("<?php\n\nclass Drupal {\n\n  const VERSION = '99.0.0';\n\n}\n");

    $this->cron();

    self::assertSame([], $this->deltaQa->updates);
  }

  /**
   * A module installed from a repository: its version comes from Git Deploy.
   */
  public function testWithoutVersion(): void {
    foreach ([NULL, 'VERSION'] as $written) {
      $this->drupalState()->set('delta_qa_test_token.deployed', '8.x-1.17');
      $this->updated('delta_qa_test_token', $written);
      $this->cron();
      self::assertSame([], $this->deltaQa->updates);

      $this->drupalState()->set('delta_qa_test_token.deployed', '8.x-1.18');
      $this->cron();
      self::assertSame([self::update('EXTENSION', FALSE, self::TOKEN_18)], $this->deltaQa->updates);

      $this->drupalState()->delete('delta_qa_test_token.deployed');
      $this->cron();
      self::assertCount(1, $this->deltaQa->updates, 'No version, nothing to say');

      $this->deltaQa->checkFinishes();
      $this->updated('delta_qa_test_token', '8.x-1.17');
      $this->cron();
      self::assertCount(2, $this->deltaQa->updates, 'Back to the version before');
      $this->deltaQa->checkFinishes();
      $this->deltaQa->updates = [];
    }

    $this->drupalState()->set('delta_qa_test_token.deployed', '8.x-1.99');
    $this->cron();
    self::assertSame([], $this->deltaQa->updates, 'Its files say a version: that one');
  }

  /**
   * Written without quotes, a version is a number: followed all the same.
   */
  public function testVersionWithoutQuotes(): void {
    $this->updated('delta_qa_test_token', 1.4);
    $this->cron();
    $this->deltaQa->checkFinishes();
    $this->updated('delta_qa_test_token', 2.0);
    $this->cron();

    self::assertSame([
      self::update('EXTENSION', FALSE, ['name' => 'Token', 'from' => '8.x-1.17', 'to' => '1.4']),
      self::update('EXTENSION', FALSE, ['name' => 'Token', 'from' => '1.4', 'to' => '2']),
    ], $this->deltaQa->updates);
  }

  /**
   * Delta-QA out of reach: said, and told again by itself.
   */
  public function testOutOfReach(): void {
    $this->deltaQa->cut('GET site');
    $this->updated('delta_qa_test_token', '8.x-1.18');
    $this->cron();
    $said = 'Delta-QA has not checked your site after Token 8.x-1.17 → 8.x-1.18 yet. Delta-QA could not be reached. The module tries again by itself.';
    $this->assertPageSays($said, 'warning');
    self::assertSame(['Connected', 1, "$said Open the Delta-QA page"], $this->statusReport());
    self::assertCount(1, $this->log);

    $this->deltaQa->accept('GET site');
    $this->clock->pass(300);
    $this->cron();

    self::assertSame([self::update('EXTENSION', FALSE, self::TOKEN_18)], $this->deltaQa->updates);
    self::assertSame(['Connected', 0, ''], $this->statusReport());
  }

  /**
   * An update Delta-QA refuses for good: said until a check follows it.
   */
  public function testRefused(): void {
    $this->deltaQa->refuse('POST updates', 402, 'PLAN_LIMIT_REACHED', params: ['limit' => 'CHECKPOINTS']);
    $this->updated('delta_qa_test_token', '8.x-1.18');
    $this->cron();
    $this->clock->pass(10800);
    $this->cron();

    self::assertCount(1, array_keys($this->deltaQa->calls, 'POST updates', TRUE));
    $said = "Delta-QA did not check your site after Token 8.x-1.17 → 8.x-1.18. This month's checkpoints are used up: checks resume on the 1st of next month, or as soon as you move to a higher plan. The next check will show what changed.";
    self::assertSame(['Connected', 2, "$said Open the Delta-QA page"], $this->statusReport());
    $this->assertPageSays($said, 'error');

    $this->deltaQa->accept('POST updates');
    $this->getSession()->getPage()->pressButton('Check now');
    $this->assertSession()->statusMessageNotExists('error');
  }

  /**
   * An update made while the pages are being visited is told after the check.
   */
  public function testBusy(): void {
    $this->updated('delta_qa_test_token', '8.x-1.18');
    $this->cron();
    $this->updated('delta_qa_test_token', '8.x-1.19');
    $this->cron();
    $this->page();
    $this->assertSession()->statusMessageNotExists('warning');

    $this->deltaQa->checkFinishes();
    $this->clock->pass(300);
    $this->cron();

    self::assertSame(self::update('EXTENSION', FALSE, ['name' => 'Token', 'from' => '8.x-1.18', 'to' => '8.x-1.19']), $this->deltaQa->updates[2]);
    self::assertTrue($this->deltaQa->isChecking());
  }

  /**
   * What moved is told before "Check now" starts its check, which names it.
   */
  public function testCheckNowNamesTheUpdate(): void {
    $this->updated('delta_qa_test_token', '8.x-1.18');
    $this->page();
    $this->getSession()->getPage()->pressButton('Check now');

    $this->assertSession()->statusMessageContains('Check started.', 'status');
    self::assertSame([self::update('EXTENSION', FALSE, self::TOKEN_18)], $this->deltaQa->updates);
    self::assertNotContains('POST verifications', $this->deltaQa->calls);
  }

  /**
   * A copy of the site tells nothing, and leaves the access of the original.
   */
  public function testCopyOfTheSite(): void {
    $this->at = 'https://staging.gooddeal.example';
    $this->updated('delta_qa_test_token', '8.x-1.18');
    $this->config('system.site')->set('name', 'Staging')->save();

    $this->cron();
    $this->clock->pass(3600);
    $this->cron();

    self::assertSame([], $this->deltaQa->calls);
    self::assertCount(1, $this->deltaQa->grants);
    $said = 'Nothing is checked at this address: this site is connected to Delta-QA at https://gooddeal.example/. If both addresses open the same site, there is nothing to do here. If the site moved, or if this copy should be checked too, choose "Connect to Delta-QA".';
    $this->assertPageSays($said, 'warning');
    $this->assertSession()->elementExists('css', '[data-delta-qa-connect]');
    self::assertSame(['Not connected', 1, "$said Connect to Delta-QA"], $this->statusReport());
  }

  /**
   * One database at two addresses has one connection: the latest.
   */
  public function testTwoAddresses(): void {
    $this->at = 'https://admin.gooddeal.example';
    $this->connect();
    $this->at = self::SITE;

    $this->assertPageSays('Nothing is checked at this address: this site is connected to Delta-QA at https://admin.gooddeal.example/.', 'warning');
  }

  /**
   * Cron run at another address, as Drush without --uri: said, never silent.
   */
  public function testCronElsewhere(): void {
    $this->updated('delta_qa_test_token', '8.x-1.18');
    $said = 'The last cron run used the address http://default, not the one of this site: updates are not reported to Delta-QA from there. Run cron at https://gooddeal.example. With Drush, add --uri=https://gooddeal.example.';

    $this->cron('http://default');

    self::assertSame([], $this->deltaQa->calls);
    $this->assertPageSays($said, 'warning');
    self::assertSame(['Connected', 1, "$said Open the Delta-QA page"], $this->statusReport());
    $this->visit('/admin/modules');
    $this->assertSession()->statusMessageContains($said, 'warning');
    $this->clock->pass(self::RECENTLY + 1);
    self::assertSame(['Connected', 1, "$said Open the Delta-QA page"], $this->statusReport(), 'Late there too: where to run it says enough');

    $this->cron();
    self::assertCount(1, $this->deltaQa->updates);
    $this->visit('/admin/modules');
    $this->assertSession()->statusMessageNotExists('warning');
    self::assertSame(['Connected', 0, ''], $this->statusReport());
  }

  /**
   * Cron reads another address of Delta-QA than the pages: said, never silent.
   *
   * As when settings.php takes it from the environment, that a crontab lacks.
   */
  public function testCronWithOtherSettings(): void {
    $this->updated('delta_qa_test_token', '8.x-1.18');
    $said = 'Cron does not report the updates of this site to Delta-QA: it runs with another PHP installation, or with other settings, than this page. Delta-QA does not check this site: the address of Delta-QA written in settings.php (delta_qa_app_url) is not a web address. Correct it, for example: https://delta-qa.example.com';

    $this->setSetting('delta_qa_app_url', '');
    $this->cron();
    $this->setSetting('delta_qa_app_url', self::APP);

    self::assertSame([], $this->deltaQa->calls);
    $this->assertPageSays($said, 'warning');
    self::assertSame(['Connected', 1, "$said Open the Delta-QA page"], $this->statusReport());

    // Where it runs first: this address is wrong whatever its settings.
    $this->setSetting('delta_qa_app_url', '');
    $this->cron('http://default');
    $this->setSetting('delta_qa_app_url', self::APP);
    $this->assertPageSays('The last cron run used the address http://default, not the one of this site', 'warning');
  }

  /**
   * The settings cron may read otherwise than the pages.
   *
   * @return array<string, array{string, string}>
   *   The setting, and what cron reads.
   */
  public static function settingsOfCron(): array {
    return [
      'another key' => ['hash_salt', 'another-salt'],
      'no key' => ['hash_salt', ''],
      'another Delta-QA' => ['delta_qa_app_url', 'https://delta-qa.example.com'],
    ];
  }

  /**
   * Cron cannot read what the pages keep: said, and nothing is forgotten.
   *
   * @dataProvider settingsOfCron
   */
  #[DataProvider('settingsOfCron')]
  public function testCronThatCannotReadTheLink(string $setting, string $there): void {
    $this->cron();
    $this->clock->pass(self::RECENTLY + 1);
    $this->updated('delta_qa_test_token', '8.x-1.18');
    $calls = $this->deltaQa->calls;
    $kept = $this->kept();
    $here = ['hash_salt' => Settings::getHashSalt(), 'delta_qa_app_url' => self::APP][$setting];
    $said = 'Cron does not report the updates of this site to Delta-QA: it runs with another PHP installation, or with other settings, than this page. Check that cron and this page get the same values for hash_salt and delta_qa_app_url from settings.php. An environment variable may be missing where cron runs. If the values match, check Reports > Recent log messages.';

    foreach (range(1, 2) as $run) {
      $this->anotherProcess([$setting => $there]);
      $this->cron();
      $this->anotherProcess([$setting => $here]);

      self::assertSame($calls, $this->deltaQa->calls, "Run $run");
      self::assertSame(array_diff_key($kept, [CronRuns::KEY => 0]), array_diff_key($this->kept(), [CronRuns::KEY => 0]), "Run $run");
      $this->assertPageSays($said, 'warning');
      self::assertSame(['Connected', 1, "$said Open the Delta-QA page"], $this->statusReport());
      $this->clock->pass(60);
    }
    self::assertCount(0, $this->log);

    $this->cron();
    self::assertCount(1, $this->deltaQa->updates);
    $this->page();
    $this->assertSession()->statusMessageNotExists('warning');
  }

  /**
   * The runs of cron of before the connection told nothing of this site.
   *
   * One that failed says nothing of it, one that went well hides nothing.
   */
  public function testCronOfBeforeTheConnection(): void {
    $goesWell = fn () => $this->cron();
    $cannotReadTheLink = function (): void {
      $here = Settings::getHashSalt();
      $this->anotherProcess(['hash_salt' => '']);
      $this->cron();
      $this->anotherProcess(['hash_salt' => $here]);
    };
    foreach ([$goesWell, $cannotReadTheLink] as $before) {
      $this->drupalState()->deleteMultiple(array_keys($this->kept()));
      $before();

      $this->connected();
      $this->page();
      $this->assertSession()->statusMessageNotExists('warning');
      self::assertSame(['Connected', 0, ''], $this->statusReport());

      $cannotReadTheLink();
      $this->assertPageSays('Cron does not report the updates of this site to Delta-QA', 'warning');
    }
  }

  /**
   * A page opened while cron runs for the first time: nothing is wrong yet.
   */
  public function testWhileCronRuns(): void {
    $this->deltaQa->withdrawAccess();
    $this->clock->meanwhile = function (): void {
      $this->clock->meanwhile = NULL;
      $this->meanwhile(function (): void {
        $this->page();
        $this->assertSession()->statusMessageNotExists('warning');
        $this->deltaQa->calls[] = 'a page';
      });
    };

    $this->cron();

    self::assertContains('a page', $this->deltaQa->calls);
  }

  /**
   * Cron run by a script that serves no request: at no address, so no site's.
   */
  public function testCronWithoutRequest(): void {
    $this->updated('delta_qa_test_token', '8.x-1.18');
    $requests = $this->service('request_stack', RequestStack::class);
    while ($requests->getCurrentRequest() !== NULL) {
      $requests->pop();
    }

    self::assertTrue($this->service('cron', CronInterface::class)->run());

    self::assertSame([], $this->deltaQa->calls);
    $this->assertPageSays('The last cron run used the address http://default, not the one of this site', 'warning');
  }

  /**
   * Visitors run cron at any address they open: one run at its own is enough.
   *
   * However many the others are: a run is forgotten once it is too old only.
   */
  public function testCronAtSeveralAddresses(): void {
    $this->cron('http://www.gooddeal.example');
    $this->clock->pass(self::RECENTLY);
    foreach (range(1, 25) as $host) {
      $this->cron("http://203.0.113.$host");
    }
    $this->page();
    $this->assertSession()->statusMessageNotExists('warning');

    $this->clock->pass(1);
    $this->assertPageSays('The last cron run used the address http://203.0.113.25, not the one of this site', 'warning');

    $kept = fn (): array => array_column((array) $this->drupalState()->get(CronRuns::KEY), 'address');
    $at = static fn (int ...$hosts): array => array_map(static fn (int $host): string => "http://203.0.113.$host", $hosts);
    $this->clock->pass(self::RECENTLY);
    $this->cron('http://203.0.113.26');
    self::assertSame($at(...range(6, 26)), $kept(), 'This run, and the latest twenty of those too old');

    $this->cron('http://203.0.113.27');
    $this->cron('http://203.0.113.28');
    $this->clock->pass(self::RECENTLY + 1);
    $this->cron('http://203.0.113.20');
    self::assertSame($at(...range(9, 19), ...range(21, 28), ...[20]), $kept(), 'Only the latest run at each address');
  }

  /**
   * What another version kept of the runs of cron is as good as none.
   */
  public function testCronRunsUnreadable(): void {
    foreach (['a text', ['a text', ['address' => self::SITE], ['at' => 1], ['address' => 1, 'at' => 1]]] as $kept) {
      $this->drupalState()->set(CronRuns::KEY, $kept);
      $this->page();
      $this->assertSession()->statusMessageNotExists('warning');
    }

    $this->cron();

    self::assertCount(1, (array) $this->drupalState()->get(CronRuns::KEY));
  }

  /**
   * Its address in http is the same site: the latest run there counts.
   */
  public function testCronInPlainHttp(): void {
    $this->cron('http://gooddeal.example');
    $this->clock->pass(self::RECENTLY);
    $this->cron();
    $this->clock->pass(1);
    $this->cron('http://default');

    $this->page();

    $this->assertSession()->statusMessageNotExists('warning');
  }

  /**
   * Cron runs no more: said once Drupal says it too, never silent.
   */
  public function testCronLate(): void {
    $said = 'Cron has not run recently on this site: Delta-QA does not know about its latest updates, and has not checked them. Look at Configuration > System > Cron, or ask your host to run cron at least once an hour. Meanwhile, choose "Check now" after each update.';
    foreach (['system.cron_last', 'install_time'] as $moment) {
      $this->drupalState()->delete('system.cron_last');
      $this->drupalState()->set($moment, $this->clock->now()->getTimestamp() - self::RECENTLY);
      $this->page();
      $this->assertSession()->statusMessageNotExists('warning');

      $this->drupalState()->set($moment, $this->clock->now()->getTimestamp() - self::RECENTLY - 1);
      $this->assertPageSays($said, 'warning');
      self::assertSame(['Connected', 1, "$said Open the Delta-QA page"], $this->statusReport());
    }
    $this->visit('/admin/modules');
    $this->assertSession()->statusMessageContains($said, 'warning');

    $this->config('system.cron')->set('threshold.requirements_warning', 10 * self::RECENTLY)->save();
    $this->page();
    $this->assertSession()->statusMessageNotExists('warning');

    $this->drupalState()->deleteMultiple(['system.cron_last', 'install_time']);
    $this->page();
    $this->assertSession()->statusMessageNotExists('warning');
  }

  /**
   * Another module stops each run of cron after this one: nothing is late here.
   *
   * Drupal then notes no run, though the updates are told.
   */
  public function testCronStoppedByAnotherModule(): void {
    $this->drupalState()->set('install_time', $this->clock->now()->getTimestamp() - self::RECENTLY - 1);
    $this->cron();
    $this->drupalState()->delete('system.cron_last');

    $this->page();
    $this->assertSession()->statusMessageNotExists('warning');

    $this->clock->pass(self::RECENTLY + 1);
    $this->assertPageSays('Cron has not run recently on this site', 'warning');
  }

  /**
   * Another process renewed the connection meanwhile: its tokens are used.
   */
  public function testRenewedByAnotherProcess(): void {
    $stored = $this->service('keyvalue', KeyValueFactoryInterface::class)->get('state');
    $before = $stored->get('delta_qa.connection');
    $this->clock->pass(3600);
    $this->cron();
    $renewed = $stored->get('delta_qa.connection');
    self::assertNotSame($before, $renewed);

    // This one read the state of Drupal before the other wrote in it.
    $this->drupalState()->set('delta_qa.connection', $before);
    $stored->set('delta_qa.connection', $renewed);
    $this->clock->pass(120);
    $this->cron();

    self::assertCount(0, $this->log);
    self::assertSame('Connected', $this->statusReport()[0]);
  }

  /**
   * Connected to another workspace while cron waits: the new link stays.
   */
  public function testConnectedAgainMeanwhile(): void {
    $this->deltaQa->withdrawAccess();
    $this->clock->meanwhile = function (): void {
      $this->clock->meanwhile = NULL;
      $this->deltaQa->workspace = 'Another workspace';
      $this->meanwhile(fn (): string => $this->connect());
    };

    $this->cron();

    self::assertCount(0, $this->log);
    self::assertSame('Connected', $this->statusReport()[0]);
    self::assertSame('under_way', $this->stateOfTheSite()['state']);
  }

  /**
   * Removed, then connected again while cron runs: the new link stays.
   *
   * Even when the access it replaces is still open.
   */
  public function testRemovedThenConnectedAgainMeanwhile(): void {
    $this->deltaQa->removeSite();
    $this->deltaQa->cut('revoke');
    $this->meanwhile(fn (): string => $this->connect());
    $this->log->exchangeArray([]);

    $this->cron();

    self::assertCount(0, $this->log);
    self::assertSame('Connected', $this->statusReport()[0]);
  }

  /**
   * The key of the site changed: cron goes on, the page offers to connect.
   *
   * Cron alone cannot tell: it may be the only one to read another key.
   */
  public function testKeysChanged(): void {
    $this->setSetting('hash_salt', 'another-salt');
    $this->updated('delta_qa_test_token', '8.x-1.18');

    $this->cron();
    self::assertCount(0, $this->log);
    $this->clock->pass(10800);
    $this->visit('/admin/modules');
    $this->cron();

    self::assertSame(['The connection kept for this site cannot be read (The stored value was sealed with another hash_salt of settings.php)'], $this->log->getArrayCopy());
    self::assertSame([], $this->deltaQa->calls);
    $this->assertPageSays('its connection is locked with the secret key of the site (hash_salt in settings.php), and this key changed.', 'warning');
    self::assertSame('Not connected', $this->statusReport()[0]);
  }

  /**
   * The site changes its name: declared again by the next cron, once.
   */
  public function testDeclaredAgain(): void {
    $this->config('system.site')->set('name', 'GoodDeal & fils')->save();

    $this->cron();
    $this->clock->pass(60);
    $this->cron();

    self::assertSame('GoodDeal & fils', $this->deltaQa->declared['name']);
    self::assertCount(1, array_keys($this->deltaQa->calls, 'PUT site', TRUE));
  }

  /**
   * A site never connected tells nothing, and the status report says so.
   */
  public function testNeverConnected(): void {
    $this->drupalState()->deleteMultiple(array_keys($this->kept()));
    $this->updated('delta_qa_test_token', '8.x-1.18');
    $this->service('update.update_hook_registry', UpdateHookRegistry::class)->setInstalledVersion('delta_qa_test_token', 10000);

    $this->cron();

    self::assertSame([], $this->deltaQa->calls);
    self::assertSame(['Not connected', -1, 'This site is not connected to Delta-QA yet. Connect to Delta-QA'], $this->statusReport());
    $this->visit('/admin/modules');
    $this->assertSession()->statusMessageNotExists();
    self::assertSame(['delta_qa.cron'], array_keys($this->kept()), 'It notes where cron runs, and nothing else');

    $this->databaseIsUpToDate();
    $this->connect();
    $this->page();
    $this->assertSession()->statusMessageNotExists('warning');
  }

}
