<?php

declare(strict_types=1);

namespace Drupal\Tests\delta_qa\Kernel;

use Drupal\Core\Theme\ComponentPluginManager;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The navigation, that takes the place of the toolbar in Drupal 11.
 *
 * @group delta_qa
 */
#[Group('delta_qa')]
#[RunTestsInSeparateProcesses]
final class NavigationTest extends DeltaQaKernelTestBase {

  private const WAITS = 'Delta-QA: a check is waiting for your review.';

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['block', 'contextual', 'file', 'layout_builder', 'layout_discovery', 'navigation'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['navigation', 'layout_builder']);
    $this->signsIn([...self::ADMINISTRATOR, 'access navigation']);
    $this->connected();
  }

  /**
   * What the navigation says, on a page of the admin.
   */
  private function navigation(string $page = '/admin/config/system/site-information'): string {
    $this->visit($page);
    $this->assertSession()->statusCodeEquals(200);
    $navigation = $this->getSession()->getPage()->find('css', '#admin-toolbar, .admin-toolbar');
    self::assertNotNull($navigation, 'The page has the navigation');
    return $navigation->getText();
  }

  /**
   * A check waits: the navigation says it, on a Drupal that has messages there.
   *
   * On another, the warning of each page of the admin says it alone.
   */
  public function testCheckWaiting(): void {
    self::assertStringNotContainsString(self::WAITS, $this->navigation());

    $this->deltaQa->checkFinishes(1);
    $this->stateOfTheSite();

    $has = $this->service('plugin.manager.sdc', ComponentPluginManager::class)->hasDefinition('navigation:message');
    self::assertSame(version_compare(\Drupal::VERSION, '11.5', '>=') || $has, $has);
    self::assertSame($has, str_contains($this->navigation(), self::WAITS));
    $this->assertSession()->statusMessageContains('Delta-QA: a page changed at the latest check.', 'warning');
    if ($has) {
      $this->assertSession()->elementExists('css', '.admin-toolbar a[href="' . self::PAGE . '"]');
    }

    $this->signsIn(['administer modules', 'access navigation']);
    self::assertStringNotContainsString(self::WAITS, $this->navigation('/admin/modules'), 'Not to a person who does not administer the site');

    $this->signsIn([...self::ADMINISTRATOR, 'access navigation']);
    $this->deltaQa->everyPageIsJudged();
    $this->stateOfTheSite();
    self::assertStringNotContainsString(self::WAITS, $this->navigation());
  }

}
