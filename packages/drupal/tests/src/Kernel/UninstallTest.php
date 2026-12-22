<?php

declare(strict_types=1);

namespace Drupal\Tests\delta_qa\Kernel;

use Drupal\Core\Extension\ModuleInstallerInterface;
use Drupal\Core\Update\UpdateHookRegistry;
use Drupal\delta_qa\AutomaticUpdates;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The uninstallation: the access withdrawn, and nothing of the module left.
 *
 * @group delta_qa
 */
#[Group('delta_qa')]
#[RunTestsInSeparateProcesses]
final class UninstallTest extends DeltaQaKernelTestBase {

  /**
   * {@inheritdoc}
   *
   * The site keeps something of all the module keeps: a check to judge, one
   * launched, an update refused, one that waits, one that does not end, a run
   * of cron, a version of Drupal installed while no one was there.
   */
  protected function setUp(): void {
    parent::setUp();
    $this->connected();
    $this->deltaQa->checkFinishes(1);
    $this->stateOfTheSite();
    $this->page();
    $this->getSession()->getPage()->pressButton('Check now');
    $this->deltaQa->refuse('POST updates', 402, 'PLAN_LIMIT_REACHED', params: ['limit' => 'CHECKPOINTS']);
    $this->updated('delta_qa_test_token', '8.x-1.18');
    $this->cron();
    $this->deltaQa->cut('POST updates');
    $this->updated('delta_qa_test_token', '8.x-1.19');
    $this->cron();
    $this->service('update.update_hook_registry', UpdateHookRegistry::class)->setInstalledVersion('delta_qa_test_token', 10000);
    $this->cron();
    $this->drupalState()->set(AutomaticUpdates::KEY, '11.0.0');
    self::assertSame([
      'delta_qa.automatic',
      'delta_qa.connection',
      'delta_qa.cron',
      'delta_qa.declared',
      'delta_qa.judgement',
      'delta_qa.launch',
      'delta_qa.next_read',
      'delta_qa.refused',
      'delta_qa.site',
      'delta_qa.told',
      'delta_qa.update_seen',
      'delta_qa.waiting',
    ], array_keys($this->kept()));
    $this->deltaQa->calls = [];
    $this->log->exchangeArray([]);
  }

  /**
   * The person uninstalls the module: nothing of it is left.
   */
  private function uninstalls(): void {
    $this->modules(static fn (ModuleInstallerInterface $installer): bool => $installer->uninstall(['delta_qa']));

    self::assertSame([], $this->kept());
    self::assertStringNotContainsString('delta_qa', (string) json_encode(\Drupal::configFactory()->listAll()));
  }

  /**
   * The access is withdrawn at Delta-QA.
   */
  public function testWithdrawn(): void {
    $this->uninstalls();

    self::assertSame(['revoke'], $this->deltaQa->calls);
    self::assertSame([], $this->deltaQa->grants);
    self::assertCount(0, $this->log);
  }

  /**
   * Delta-QA out of reach: uninstalled all the same, the log says it.
   */
  public function testOutOfReach(): void {
    $this->deltaQa->cut('revoke');

    $this->uninstalls();

    self::assertCount(1, $this->log);
    self::assertStringStartsWith('The access this site no longer uses could not be withdrawn: withdraw it in Delta-QA (', (string) $this->log[0]);
    self::assertDoesNotMatchRegularExpression('/refresh-|access-/', (string) $this->log[0]);
  }

  /**
   * Sealed with another key, the access cannot be withdrawn: the log says it.
   */
  public function testKeysChanged(): void {
    $this->setSetting('hash_salt', 'another-salt');

    $this->uninstalls();

    self::assertSame([], $this->deltaQa->calls);
    self::assertSame(['Delta-QA Safe Updates is uninstalled, but the secret key of this site (hash_salt in settings.php) changed since it was connected: its access could not be withdrawn. Withdraw it in Delta-QA.'], $this->log->getArrayCopy());
  }

  /**
   * Uninstalled from a copy: the access of the original stays.
   */
  public function testCopyOfTheSite(): void {
    $this->at = 'https://staging.gooddeal.example';

    $this->uninstalls();

    self::assertSame([], $this->deltaQa->calls);
    self::assertCount(1, $this->deltaQa->grants);
    self::assertSame(['Delta-QA Safe Updates is uninstalled at another address than the one this site was connected at: the access of the site at Delta-QA was not withdrawn. If this is the connected site, withdraw it in Delta-QA; with Drush, --uri names the address of the site.'], $this->log->getArrayCopy());
  }

  /**
   * A wrong address of Delta-QA in settings.php does not keep the module.
   */
  public function testWrongAddressOfDeltaQa(): void {
    $this->setSetting('delta_qa_app_url', 'delta-qa.example.com');

    $this->uninstalls();

    self::assertSame([], $this->deltaQa->calls);
    self::assertSame(['Delta-QA Safe Updates is uninstalled, but it could not work on this site: the address of Delta-QA in settings.php (delta_qa_app_url) is not a web address, or PHP has no sodium extension. The access of this site was not withdrawn. If this is the connected site, withdraw it in Delta-QA.'], $this->log->getArrayCopy());
  }

  /**
   * The addresses of Delta-QA settings.php may hold.
   *
   * @return array<string, array{string}>
   *   The address.
   */
  public static function addressesOfDeltaQa(): array {
    return ['its own' => [self::APP], 'a wrong one' => ['delta-qa.example.com']];
  }

  /**
   * A site never connected leaves without a word: it has no access to withdraw.
   *
   * @dataProvider addressesOfDeltaQa
   */
  #[DataProvider('addressesOfDeltaQa')]
  public function testNeverConnected(string $address): void {
    $this->drupalState()->deleteMultiple(array_keys($this->kept()));
    $this->setSetting('delta_qa_app_url', $address);

    $this->uninstalls();

    self::assertSame([], $this->deltaQa->calls);
    self::assertCount(0, $this->log);
  }

}
