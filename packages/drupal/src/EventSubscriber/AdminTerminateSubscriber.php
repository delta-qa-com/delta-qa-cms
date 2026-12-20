<?php

declare(strict_types=1);

namespace Drupal\delta_qa\EventSubscriber;

use Drupal\Core\Routing\RouteObjectInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\delta_qa\AdminDisplay;
use Drupal\delta_qa\PendingJudgement;
use Drupal\delta_qa\UpdateWatch;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Route;

/**
 * Once a page of the admin is sent: what moved, and the last verification.
 *
 * An update made in the admin is seen by the versions it changed, and planned
 * for the queue; the state of the last verification is read again when it is
 * no longer fresh. Both after the page reached the browser: the admin never
 * waits for Delta-QA.
 */
final class AdminTerminateSubscriber implements EventSubscriberInterface {

  public function __construct(
    private readonly AccountInterface $account,
    private readonly UpdateWatch $updates,
    private readonly PendingJudgement $judgement,
  ) {
  }

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [KernelEvents::TERMINATE => 'onTerminate'];
  }

  /**
   * After a page of the admin, for a person who administers the site.
   */
  public function onTerminate(TerminateEvent $event): void {
    if (!$event->isMainRequest() || !$this->account->hasPermission(AdminDisplay::PERMISSION)) {
      return;
    }
    $route = $event->getRequest()->attributes->get(RouteObjectInterface::ROUTE_OBJECT);
    if (!$route instanceof Route || !$route->getOption('_admin_route')) {
      return;
    }
    $this->updates->check();
    $this->judgement->refreshIfStale();
  }

}
