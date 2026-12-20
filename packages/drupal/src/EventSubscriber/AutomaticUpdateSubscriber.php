<?php

declare(strict_types=1);

namespace Drupal\delta_qa\EventSubscriber;

use Drupal\delta_qa\UpdateWatch;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Notes an update Automatic Updates applies by itself, from cron or console.
 *
 * Package Manager says each update it applies; the updates Automatic Updates
 * makes unattended are applied by its console sandbox manager. The next change
 * of versions is then said as automatic. Without Package Manager, nothing here
 * is ever called.
 */
final class AutomaticUpdateSubscriber implements EventSubscriberInterface {

  /**
   * The event Package Manager dispatches once an update is applied.
   */
  public const POST_APPLY = 'Drupal\package_manager\Event\PostApplyEvent';

  /**
   * The classes of Automatic Updates that update with no person in the admin.
   */
  private const UNATTENDED = [
    'Drupal\automatic_updates\ConsoleUpdateSandboxManager',
    'Drupal\automatic_updates\ConsoleUpdateStage',
    'Drupal\automatic_updates\CronUpdateStage',
  ];

  public function __construct(private readonly UpdateWatch $updates) {
  }

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [self::POST_APPLY => 'onPostApply'];
  }

  /**
   * An update was applied: notes it when no person made it.
   */
  public function onPostApply(object $event): void {
    $sandbox = match (TRUE) {
      property_exists($event, 'sandboxManager') => $event->sandboxManager,
      property_exists($event, 'stage') => $event->stage,
      method_exists($event, 'getStage') => $event->getStage(),
      default => throw new \UnexpectedValueException('Package Manager said an update without its sandbox manager: ' . $event::class),
    };
    foreach (self::UNATTENDED as $class) {
      if (is_object($sandbox) && is_a($sandbox, $class)) {
        $this->updates->automaticUpdateApplied();
        return;
      }
    }
  }

}
