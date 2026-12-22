<?php

declare(strict_types=1);

namespace Drupal\delta_qa\EventSubscriber;

use Drupal\Core\Routing\RouteObjectInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\delta_qa\AdminDisplay;
use Drupal\delta_qa\PendingJudgement;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Route;

/**
 * Once a page of the admin is sent: reads again the check that may wait.
 *
 * The browser has the page already: it is shown without waiting for Delta-QA.
 */
final class AdminTerminateSubscriber implements EventSubscriberInterface {

  public function __construct(
    private readonly AccountInterface $account,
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
    $page = $event->getRequest()->attributes;
    $route = $page->get(RouteObjectInterface::ROUTE_OBJECT);
    $name = $page->get(RouteObjectInterface::ROUTE_NAME);
    if (
      $route instanceof Route && $route->getOption('_admin_route')
      // The script of the page of the module reads the site itself.
      && is_string($name) && !str_starts_with($name, 'delta_qa.')
      && $this->account->hasPermission(AdminDisplay::PERMISSION)
    ) {
      $this->judgement->refreshIfStale();
    }
  }

}
