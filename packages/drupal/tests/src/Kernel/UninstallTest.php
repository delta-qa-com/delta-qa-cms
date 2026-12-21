<?php

declare(strict_types=1);

namespace Drupal\Tests\delta_qa\Kernel;

use Drupal\delta_qa\CmsCore\Exception\TransportException;
use Drupal\Core\Extension\ModuleInstallerInterface;
use Drupal\Core\State\StateInterface;
use Drupal\delta_qa\Linking;
use Drupal\delta_qa\StateConnectionStore;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Uninstalling the module withdraws its access at Delta-QA, then forgets.
 *
 * @group delta_qa
 */
#[Group('delta_qa')]
#[RunTestsInSeparateProcesses]
final class UninstallTest extends DeltaQaKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installSchema('user', ['users_data']);
  }

  /**
   * Uninstalls the module, and answers the state that follows.
   */
  private function uninstall(): StateInterface {
    $this->service('module_installer', ModuleInstallerInterface::class)->uninstall(['delta_qa']);
    return $this->service('state', StateInterface::class);
  }

  /**
   * The refresh token is revoked, and every key of the module deleted.
   */
  public function testWithdrawsTheAccessThenForgets(): void {
    $this->linked();
    $delta = $this->delta();
    $this->answerTheServer();
    $delta->answer(200);

    $state = $this->uninstall();

    self::assertSame(['GET /.well-known/oauth-authorization-server', 'POST /oauth/revoke'], $delta->calls());
    parse_str((string) $delta->requests[1]->body, $form);
    self::assertSame([
      'token' => 'dqr_refresh-of-the-test',
      'token_type_hint' => 'refresh_token',
      'client_id' => 'client-1',
    ], $form);
    self::assertNull($state->get(StateConnectionStore::KEY));
    self::assertNull($state->get(Linking::SITE_KEY));
  }

  /**
   * Delta-QA out of reach never keeps the module installed, nor its tokens.
   */
  public function testUninstallsWhenDeltaQaIsOutOfReach(): void {
    $this->linked();
    $this->delta()->fail(new TransportException('No answer from GET ' . self::APP));

    $state = $this->uninstall();

    self::assertFalse(\Drupal::moduleHandler()->moduleExists('delta_qa'));
    self::assertNull($state->get(StateConnectionStore::KEY));
  }

}
