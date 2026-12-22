<?php

declare(strict_types=1);

namespace Drupal\Tests\delta_qa\Kernel;

use Drupal\Core\Extension\ModuleInstallerInterface;
use Drupal\Core\Lock\LockBackendInterface;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\system\Controller\DbUpdateController;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;

/**
 * A PHP without its sodium extension: said, and nothing of the site breaks.
 *
 * @group delta_qa
 */
#[Group('delta_qa')]
#[RunTestsInSeparateProcesses]
final class WithoutSodiumTest extends DeltaQaKernelTestBase {

  private const SAID = 'Delta-QA needs the sodium extension of PHP to keep the connection of this site confidential. Ask your host to turn it on.';

  /**
   * Whether the PHP of the site has sodium: read by the function_exists() stub.
   */
  public static bool $sodium = TRUE;

  /**
   * {@inheritdoc}
   *
   * GoodDeal was connected, then moved to such a PHP.
   */
  protected function setUp(): void {
    require_once __DIR__ . '/../../stubs/function_exists.php';
    parent::setUp();
    $this->connected();
    self::$sodium = FALSE;
  }

  /**
   * The installation is refused there, with what to ask for.
   */
  public function testInstallation(): void {
    require_once \Drupal::root() . '/core/includes/install.inc';
    $messenger = $this->service('messenger', MessengerInterface::class);

    self::assertFalse(drupal_check_module('delta_qa'));
    self::assertSame([self::SAID], array_map(static fn (string|\Stringable $message): string => (string) $message, $messenger->deleteAll()['error'] ?? []));

    self::$sodium = TRUE;
    self::assertTrue(drupal_check_module('delta_qa'));
    self::assertSame([], $messenger->all());
  }

  /**
   * The module stops, and says why wherever it speaks; the site goes on.
   */
  public function testTheModuleStops(): void {
    $this->updated('delta_qa_test_token', '8.x-1.18');

    $this->assertPageSays(self::SAID, 'error');
    $this->assertSession()->elementNotExists('css', '[data-delta-qa-status], [data-delta-qa-connect]');
    self::assertSame(['Not connected', 2, self::SAID], $this->statusReport());
    $this->visit('/admin/modules');
    $this->assertSession()->statusMessageContains(self::SAID, 'warning');
    $this->assertSession()->elementTextEquals('css', '[data-drupal-messages] a[href="' . self::PAGE . '"]', 'Open the Delta-QA page');
    $this->cron();
    self::assertSame([], $this->deltaQa->calls);

    self::$sodium = TRUE;
    $this->assertPageSays('This site is connected to Delta-QA', 'status');
    $this->cron();
    self::assertCount(1, $this->deltaQa->updates);
  }

  /**
   * Only the PHP that runs cron has none: the pages say why nothing is told.
   */
  public function testCronOnly(): void {
    $this->updated('delta_qa_test_token', '8.x-1.18');
    $said = 'Cron does not report the updates of this site to Delta-QA: it runs with another PHP installation, or with other settings, than this page. ' . self::SAID;
    $cronWithoutSodium = function (): void {
      self::$sodium = FALSE;
      $this->cron();
      self::$sodium = TRUE;
    };

    $cronWithoutSodium();

    self::assertSame([], $this->deltaQa->calls);
    $this->assertPageSays($said, 'warning');
    self::assertSame(['Connected', 1, "$said Open the Delta-QA page"], $this->statusReport());
    $this->visit('/admin/modules');
    $this->assertSession()->statusMessageContains($said, 'warning');
    $lock = $this->service('lock', LockBackendInterface::class);
    self::assertTrue($lock->acquire('cron'));
    $this->assertPageSays($said, 'warning');
    $lock->release('cron');

    $this->cron();
    self::assertCount(1, $this->deltaQa->updates);
    $cronWithoutSodium();
    $this->page();
    $this->assertSession()->statusMessageNotExists('warning');

    $this->clock->pass(self::RECENTLY + 1);
    $cronWithoutSodium();
    $this->assertPageSays($said, 'warning');

    $this->visit('/admin/modules');
    $this->sentTo((string) $this->getSession()->getPage()->findLink('Hide this message')?->getAttribute('href'));
    $this->visit('/admin/modules');
    $this->assertSession()->statusMessageNotExists();
    $this->setSetting('delta_qa_app_url', '');
    $this->cron();
    $this->setSetting('delta_qa_app_url', self::APP);
    $this->visit('/admin/modules');
    $this->assertSession()->statusMessageContains('the address of Delta-QA written in settings.php (delta_qa_app_url) is not a web address', 'warning');
  }

  /**
   * The module does not hold back the database updates of the others.
   */
  public function testDatabaseUpdates(): void {
    // As update.php does: it is no page of the site.
    $answer = function (string $address): string {
      $request = Request::create(self::SITE . $address);
      return $this->answers($request, fn (): string => (string) DbUpdateController::create($this->container)->handle('selection', $request)->getContent());
    };

    self::assertStringNotContainsString('Delta-QA', $answer('/update.php/selection'));
    // Drupal may warn of something else first, an old PHP: the person goes on.
    self::assertStringContainsString('No pending updates.', $answer('/update.php/selection?continue=1'));
  }

  /**
   * Uninstalled there: nothing is left, the log says the access stays open.
   */
  public function testUninstalled(): void {
    $this->modules(static fn (ModuleInstallerInterface $installer): bool => $installer->uninstall(['delta_qa']));

    self::assertSame([], $this->kept());
    self::assertSame([], $this->deltaQa->calls);
    self::assertSame(['Delta-QA Safe Updates is uninstalled, but it could not work on this site: the address of Delta-QA in settings.php (delta_qa_app_url) is not a web address, or PHP has no sodium extension. The access of this site was not withdrawn. If this is the connected site, withdraw it in Delta-QA.'], $this->log->getArrayCopy());
  }

}
