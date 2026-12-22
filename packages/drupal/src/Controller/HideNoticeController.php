<?php

declare(strict_types=1);

namespace Drupal\delta_qa\Controller;

use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Url;
use Drupal\delta_qa\NotCheckedNotice;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * The link "Hide this message": the person knows why the site is not checked.
 */
final class HideNoticeController implements ContainerInjectionInterface {

  public function __construct(private readonly NotCheckedNotice $notice) {
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self($container->get('delta_qa.not_checked_notice'));
  }

  /**
   * Hides it, then goes back where the person was.
   */
  public function hide(Request $request): RedirectResponse {
    $this->notice->hide((string) $request->query->get('reason', ''));
    // Drupal follows the "destination" of the link instead.
    return new RedirectResponse(Url::fromRoute('delta_qa.settings', [], ['absolute' => TRUE])->toString(TRUE)->getGeneratedUrl());
  }

}
