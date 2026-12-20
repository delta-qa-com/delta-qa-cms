<?php

declare(strict_types=1);

namespace Drupal\Tests\delta_qa\Kernel;

use Drupal\automatic_updates\ConsoleUpdateSandboxManager;
use Drupal\Core\Queue\DelayedRequeueException;
use Drupal\Core\Queue\QueueFactory;
use Drupal\Core\Routing\RouteObjectInterface;
use Drupal\delta_qa\EventSubscriber\AutomaticUpdateSubscriber;
use Drupal\Core\Extension\InfoParserInterface;
use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\Extension\ThemeExtensionList;
use Drupal\delta_qa\InstalledSoftware;
use Drupal\delta_qa\PendingJudgement;
use Drupal\delta_qa\UpdateDelivery;
use Drupal\delta_qa\UpdateWatch;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Route;

/**
 * An update finished is seen by its versions, and said from the queue.
 *
 * @group delta_qa
 */
#[Group('delta_qa')]
#[RunTestsInSeparateProcesses]
final class UpdatesTest extends DeltaQaKernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->watch()->snapshot();
  }

  /**
   * The watch of the updates.
   */
  private function watch(): UpdateWatch {
    return $this->service('delta_qa.update_watch', UpdateWatch::class);
  }

  /**
   * The items waiting in the queue of the module.
   *
   * @return list<array<array-key, mixed>>
   *   Each item.
   */
  private function queued(): array {
    $queue = $this->service('queue', QueueFactory::class)->get(UpdateDelivery::QUEUE);
    $items = [];
    while (is_object($item = $queue->claimItem())) {
      $data = get_object_vars($item)['data'] ?? NULL;
      self::assertIsArray($data);
      $items[] = $data;
      $queue->deleteItem($item);
    }
    return $items;
  }

  /**
   * Cron runs.
   */
  private function cron(): void {
    $this->container->get('cron')->run();
  }

  /**
   * An update made by Composer is seen at the next cron, and said.
   */
  public function testCronSaysAnUpdateMadeByComposer(): void {
    $this->linked();
    $this->state()->set(PendingJudgement::READ_KEY, \Drupal::time()->getCurrentTime());
    $this->software()->versions['module']['token']['version'] = '8.x-1.18';
    $this->delta()->answer(202, ['id' => 'v-1']);

    $this->cron();

    self::assertSame(['POST /api/cms/v1/sites/s-1/updates'], $this->delta()->calls());
    self::assertSame([
      'kind' => 'EXTENSION',
      'automatic' => FALSE,
      'items' => [['name' => 'Token', 'from' => '8.x-1.17', 'to' => '8.x-1.18']],
    ], $this->delta()->bodyOf('POST /api/cms/v1/sites/s-1/updates'));
    $this->cron();
    self::assertCount(1, $this->delta()->calls(), 'An update is said once');
  }

  /**
   * Drupal and the theme each make their own call, of their own kind.
   */
  public function testEachKindIsSaidApart(): void {
    $this->linked();
    $this->software()->versions['core']['drupal']['version'] = '11.5.1';
    $this->software()->versions['theme']['gin']['version'] = '5.0.2';
    // A module installed is no update.
    $this->software()->versions['module']['pathauto'] = ['name' => 'Pathauto', 'version' => '8.x-1.13'];

    $this->watch()->check();

    $updates = array_map(static fn (array $item): mixed => $item['update'], $this->queued());
    self::assertSame([
      ['kind' => 'CORE', 'automatic' => FALSE, 'items' => [['name' => 'Drupal', 'from' => '11.5.0', 'to' => '11.5.1']]],
      ['kind' => 'THEME', 'automatic' => FALSE, 'items' => [['name' => 'Gin', 'from' => '5.0.1', 'to' => '5.0.2']]],
    ], $updates);
  }

  /**
   * An update Automatic Updates applies from cron is said as automatic.
   */
  public function testAnUnattendedUpdateIsAutomatic(): void {
    require_once __DIR__ . '/../../stubs/ConsoleUpdateSandboxManager.php';
    $this->linked();
    $event = new class (new ConsoleUpdateSandboxManager()) {

      public function __construct(public readonly object $sandboxManager) {
      }

    };
    $this->service('event_dispatcher', EventDispatcherInterface::class)->dispatch($event, AutomaticUpdateSubscriber::POST_APPLY);
    $this->software()->versions['core']['drupal']['version'] = '11.5.1';

    $this->watch()->check();

    $items = $this->queued();
    self::assertCount(1, $items);
    self::assertIsArray($items[0]['update']);
    self::assertTrue($items[0]['update']['automatic']);
  }

  /**
   * An update made in the admin is seen once the page is sent.
   */
  public function testPageOfTheAdminSeesAnUpdate(): void {
    $this->linked();
    $this->setUpCurrentUser([], ['administer site configuration']);
    $this->state()->set(PendingJudgement::READ_KEY, \Drupal::time()->getCurrentTime());
    $this->software()->versions['module']['token']['version'] = '8.x-1.18';
    $request = Request::create('/admin/reports/updates');
    $request->attributes->set(RouteObjectInterface::ROUTE_OBJECT, new Route('/admin/reports/updates', [], [], ['_admin_route' => TRUE]));
    $kernel = $this->service('http_kernel', HttpKernelInterface::class);

    $this->service('event_dispatcher', EventDispatcherInterface::class)
      ->dispatch(new TerminateEvent($kernel, $request, new Response()), KernelEvents::TERMINATE);

    self::assertCount(1, $this->queued());
    self::assertSame([], $this->delta()->calls(), 'The page calls nothing: cron says the update');
  }

  /**
   * A site not linked says nothing, and keeps its versions.
   */
  public function testSiteNotLinkedSaysNothing(): void {
    $this->software()->versions['module']['token']['version'] = '8.x-1.18';

    $this->watch()->check();

    self::assertSame([], $this->queued());
    $this->linked();
    $this->watch()->check();
    self::assertSame([], $this->queued(), 'An update made before the link is not said after');
  }

  /**
   * While a verification visits the pages, the update comes back later.
   */
  public function testBusySiteHearsTheUpdateLater(): void {
    $this->linked();
    $delivery = $this->service('delta_qa.update_delivery', UpdateDelivery::class);
    $item = [
      'update' => [
        'kind' => 'EXTENSION',
        'automatic' => FALSE,
        'items' => [['name' => 'Token', 'from' => '8.x-1.17', 'to' => '8.x-1.18']],
      ],
      'since' => \Drupal::time()->getCurrentTime(),
    ];
    $this->refuse(409, 'SITE_VERIFICATION_BUSY');

    try {
      $delivery->send($item);
      self::fail('A busy site must put the item back');
    }
    catch (DelayedRequeueException $later) {
      self::assertSame(UpdateDelivery::RETRY_SECONDS, $later->getDelay());
    }

    $this->refuse(409, 'SITE_VERIFICATION_BUSY');
    $delivery->send(['since' => $item['since'] - UpdateDelivery::GIVE_UP_SECONDS] + $item);
    self::assertSame('Token 8.x-1.17 → 8.x-1.18', $delivery->failure()['update'] ?? NULL);

    $this->delta()->answer(204);
    $delivery->send($item);
    self::assertNull($delivery->failure(), 'An update said clears the failure');
  }

  /**
   * The versions are read from the files of the modules not part of Drupal.
   */
  public function testReadsTheVersionsOfTheModulesOfTheSite(): void {
    $this->enableModules(['delta_qa_test_versioned']);
    $software = new InstalledSoftware(
      $this->service('extension.list.module', ModuleExtensionList::class),
      $this->service('extension.list.theme', ThemeExtensionList::class),
      $this->service('info_parser', InfoParserInterface::class),
      $this->root,
    );

    $current = $software->current();

    self::assertSame(['drupal' => ['name' => 'Drupal', 'version' => \Drupal::VERSION]], $current['core']);
    self::assertSame([
      'delta_qa_test_versioned' => ['name' => 'Delta-QA test: a versioned module', 'version' => '8.x-1.17'],
    ], $current['module']);
  }

}
