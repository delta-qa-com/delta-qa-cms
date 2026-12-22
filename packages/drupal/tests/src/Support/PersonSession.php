<?php

declare(strict_types=1);

namespace Drupal\Tests\delta_qa\Support;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * The session of the person, the same from one page to the next.
 *
 * A kernel test gives each request a session of its own, that ends with it.
 */
final class PersonSession implements EventSubscriberInterface {

  public function __construct(private readonly SessionInterface $session) {
  }

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [KernelEvents::REQUEST => ['resume', 1000]];
  }

  /**
   * Gives the request the session of the person, before anything reads it.
   */
  public function resume(RequestEvent $event): void {
    $event->getRequest()->setSession($this->session);
  }

}
