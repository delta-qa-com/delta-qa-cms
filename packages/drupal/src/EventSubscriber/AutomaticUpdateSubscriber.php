<?php

declare(strict_types=1);

namespace Drupal\delta_qa\EventSubscriber;

use Drupal\delta_qa\AutomaticUpdates;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Notes an update the Automatic Updates module applies by itself.
 *
 * Package Manager says each update it applies, whoever asked for it; those no
 * person asked for come from the console of Automatic Updates. Without Package
 * Manager, nothing here is ever called.
 */
final class AutomaticUpdateSubscriber implements EventSubscriberInterface {

  /**
   * The event Package Manager dispatches once the new files are in place.
   */
  public const POST_APPLY = 'Drupal\package_manager\Event\PostApplyEvent';

  /**
   * What applies the updates no person asked for, one release after the other.
   */
  private const UNATTENDED = [
    'Drupal\automatic_updates\ConsoleUpdateSandboxManager',
    'Drupal\automatic_updates\ConsoleUpdateStage',
  ];

  public function __construct(
    private readonly AutomaticUpdates $updates,
    private readonly LoggerInterface $logger,
  ) {
  }

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [self::POST_APPLY => 'onPostApply'];
  }

  /**
   * An update was applied: notes it when no person asked for it.
   *
   * Never raises: the update of the site goes on after this event.
   */
  public function onPostApply(object $event): void {
    $said = get_object_vars($event);
    $applied = $said['sandboxManager'] ?? $said['stage'] ?? NULL;
    if (!is_object($applied)) {
      $this->logger->warning('Package Manager applied an update without saying what asked for it: Delta-QA is told a person did.');
      return;
    }
    foreach (self::UNATTENDED as $class) {
      if (is_a($applied, $class)) {
        $this->updates->note();
        return;
      }
    }
  }

}
