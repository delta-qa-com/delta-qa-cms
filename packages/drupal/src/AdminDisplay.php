<?php

declare(strict_types=1);

namespace Drupal\delta_qa;

use Drupal\delta_qa\CmsCore\Campaign;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Routing\AdminContext;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;

/**
 * What the admin shows while the last verification waits for a judgement.
 *
 * A warning message at the top of each page of the admin, as Drupal draws its
 * own, and the item of the module in the toolbar with a « 1 », in the style of
 * the badges of the toolbar of Drupal: never a color of its own.
 */
final class AdminDisplay {

  use StringTranslationTrait;

  public const PERMISSION = 'administer site configuration';

  public function __construct(
    private readonly PendingJudgement $judgement,
    private readonly Linking $linking,
    private readonly AccountInterface $account,
    private readonly AdminContext $adminContext,
    private readonly ModuleHandlerInterface $modules,
  ) {
  }

  /**
   * The message at the top of the pages of the admin.
   *
   * @param array<string, mixed> $pageTop
   *   The top of the page.
   */
  public function pageTop(array &$pageTop): void {
    $pageTop['delta_qa'] = [
      '#cache' => [
        'tags' => [PendingJudgement::CACHE_TAG],
        'contexts' => ['user.permissions', 'url.path'],
      ],
    ];
    if (!$this->adminContext->isAdminRoute() || !$this->account->hasPermission(self::PERMISSION)) {
      return;
    }
    $state = $this->judgement->state();
    if ($state === NULL) {
      return;
    }
    $pageTop['delta_qa'] += [
      '#theme' => 'status_messages',
      '#message_list' => [
        'warning' => [[
          '#type' => 'inline_template',
          '#template' => '{{ sentence }} <a href="{{ url }}" target="_blank" rel="noopener">{{ link }}</a>',
          '#context' => [
            'sentence' => $this->judgement->sentence($state),
            'url' => AppUrl::campaign()->link($state['url'], Campaign::NOTICE),
            'link' => $this->t('Review the changes'),
          ],
        ],
        ],
      ],
      '#status_headings' => ['warning' => $this->t('Warning message')],
      '#attributes' => ['data-delta-qa-judgement' => ''],
    ];
  }

  /**
   * The item of the module in the toolbar, with its « 1 » while it waits.
   *
   * @return array<string, mixed>
   *   The items of hook_toolbar().
   */
  public function toolbar(): array {
    $cache = ['tags' => [PendingJudgement::CACHE_TAG], 'contexts' => ['user.permissions']];
    if (!$this->account->hasPermission(self::PERMISSION) || $this->linking->linkedSite() === NULL) {
      return ['delta_qa' => ['#cache' => $cache]];
    }
    $title = ['#markup' => $this->t('Delta-QA')];
    $attached = [];
    // The badge of the toolbar of Drupal, styled by Drupal when its
    // navigation is there.
    $badge = $this->modules->moduleExists('navigation') ? ['library' => ['core/components.navigation--badge']] : [];
    if ($this->judgement->state() !== NULL) {
      $title = [
        'label' => ['#markup' => $this->t('Delta-QA')],
        'count' => [
          '#type' => 'html_tag',
          '#tag' => 'span',
          '#value' => '1',
          '#attributes' => ['class' => ['toolbar-badge', 'toolbar-badge--warning'], 'aria-hidden' => 'true'],
        ],
        'said' => [
          '#type' => 'html_tag',
          '#tag' => 'span',
          '#value' => $this->t('A check is waiting for your review.'),
          '#attributes' => ['class' => ['visually-hidden']],
        ],
      ];
      $attached = $badge;
    }
    return [
      'delta_qa' => [
        '#type' => 'toolbar_item',
        '#weight' => 100,
        '#cache' => $cache,
        '#attached' => $attached,
        'tab' => [
          '#type' => 'link',
          '#title' => $title,
          '#url' => Url::fromRoute('delta_qa.settings'),
          '#attributes' => [
            'class' => ['toolbar-item', 'toolbar-icon', 'toolbar-icon-delta-qa'],
            'data-delta-qa-toolbar' => '',
          ],
        ],
      ],
    ];
  }

}
