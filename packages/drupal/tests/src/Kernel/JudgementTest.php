<?php

declare(strict_types=1);

namespace Drupal\Tests\delta_qa\Kernel;

use Drupal\Core\Render\RendererInterface;
use Drupal\Core\Routing\RouteObjectInterface;
use Drupal\delta_qa\AdminDisplay;
use Drupal\delta_qa\PendingJudgement;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Route;

/**
 * The admin says that the last verification waits for the judgement.
 *
 * @group delta_qa
 */
#[Group('delta_qa')]
#[RunTestsInSeparateProcesses]
final class JudgementTest extends DeltaQaKernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->linked();
    $this->setUpCurrentUser([], ['administer site configuration']);
    // A page of the admin.
    $request = Request::create('/admin/config');
    $request->attributes->set(RouteObjectInterface::ROUTE_OBJECT, new Route('/admin/config', [], [], ['_admin_route' => TRUE]));
    $request->setSession($this->container->get('request_stack')->getSession());
    $this->container->get('request_stack')->push($request);
  }

  /**
   * The judgement as the module keeps it.
   */
  private function judgement(): PendingJudgement {
    return $this->service('delta_qa.judgement', PendingJudgement::class);
  }

  /**
   * The message at the top of the page, as text; empty when none.
   */
  private function message(): string {
    $top = [];
    $this->service('delta_qa.admin_display', AdminDisplay::class)->pageTop($top);
    $rendered = $this->service('renderer', RendererInterface::class)->renderInIsolation($top);
    return trim((string) preg_replace('/\s+/', ' ', strip_tags((string) $rendered)));
  }

  /**
   * The item of the module in the toolbar, as HTML.
   */
  private function toolbar(): string {
    $item = $this->service('delta_qa.admin_display', AdminDisplay::class)->toolbar()['delta_qa'];
    self::assertIsArray($item);
    self::assertIsArray($item['tab']);
    return (string) $this->service('renderer', RendererInterface::class)->renderInIsolation($item['tab']);
  }

  /**
   * Pages changed after an update: the message names it, the toolbar has 1.
   */
  public function testSaysThePagesThatChangedAfterAnUpdate(): void {
    $this->delta()->answer(200, self::site(2, ['Token 8.x-1.17 → 8.x-1.18, Pathauto 8.x-1.12 → 8.x-1.13']));

    $this->judgement()->refresh();

    self::assertSame('Warning message Delta-QA: 2 pages changed after Token 8.x-1.18, Pathauto 8.x-1.13. It is up to you to say whether it is an evolution or a regression. See the verification', $this->message());
    self::assertStringContainsString('<span class="toolbar-badge toolbar-badge--warning" aria-hidden="true">1</span>', $this->toolbar());
    self::assertStringNotContainsString('style=', $this->toolbar(), 'The 1 takes the style of Drupal, never a color of its own');
  }

  /**
   * One page changed after « Verify now »: the message says the verification.
   */
  public function testSaysOnePageChangedAtTheLatestVerification(): void {
    $this->delta()->answer(200, self::site(1));

    $this->judgement()->refresh();

    self::assertStringContainsString('Delta-QA: a page changed at the latest verification.', $this->message());
  }

  /**
   * Judged in Delta-QA, or nothing changed: the message and the 1 leave.
   */
  public function testLeavesOnceJudged(): void {
    $this->delta()->answer(200, self::site(2, ['Drupal 11.5.0 → 11.5.1']));
    $this->judgement()->refresh();
    $this->delta()->answer(200, self::site(0, ['Drupal 11.5.0 → 11.5.1']));

    $this->judgement()->refresh();

    self::assertSame('', $this->message());
    self::assertStringNotContainsString('toolbar-badge', $this->toolbar());
  }

  /**
   * Delta-QA out of reach: the state read before stays.
   */
  public function testKeepsWhatItReadWhenDeltaQaIsOutOfReach(): void {
    $this->delta()->answer(200, self::site(1));
    $this->judgement()->refresh();
    $this->delta()->answer(503, [
      'code' => 'SERVER_STARTING',
      'message' => 'Starting.',
      'params' => new \stdClass(),
      'ticket' => 'T-1',
    ]);

    $this->judgement()->refresh();

    self::assertNotSame('', $this->message());
  }

  /**
   * The state is read again only when it is no longer fresh.
   */
  public function testReadsAgainOnlyWhenStale(): void {
    $this->delta()->answer(200, self::site(1));
    $this->judgement()->refresh();

    $this->judgement()->refreshIfStale();

    self::assertCount(1, $this->delta()->calls());
  }

}
