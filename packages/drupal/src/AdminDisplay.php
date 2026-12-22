<?php

declare(strict_types=1);

namespace Drupal\delta_qa;

use Drupal\Component\Plugin\PluginManagerInterface;
use Drupal\Component\Render\FormattableMarkup;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\Core\Routing\AdminContext;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Drupal\delta_qa\CmsCore\Campaign;

/**
 * What the pages of the admin say, whatever they are about.
 *
 * A check that waits for a judgement: a warning on each page, a "1" in the
 * toolbar, or a message in the navigation that replaces it. A site no longer
 * checked: a warning where updates are made, so that no one counts on it.
 */
final class AdminDisplay {

  use StringTranslationTrait;

  public const PERMISSION = 'administer site configuration';

  /**
   * The page of the module says all of this itself; a batch shows no message.
   */
  private const SILENT = ['delta_qa.settings', 'system.batch_page.html'];

  /**
   * Where a person comes to update the site.
   */
  private const ABOUT_UPDATES = [
    'system.admin',
    'system.admin_config',
    'system.modules_list',
    'system.themes_page',
    'update.status',
    // Drupal 10 only.
    'update.report_update',
    'update.module_update',
    'update.theme_update',
  ];

  /**
   * What draws a message in the navigation, where this Drupal has it.
   */
  private const NAVIGATION_MESSAGE = 'navigation:message';

  public function __construct(
    private readonly DeltaQa $deltaQa,
    private readonly PendingJudgement $judgement,
    private readonly NotCheckedNotice $notChecked,
    private readonly Messages $messages,
    private readonly AccountInterface $account,
    private readonly RouteMatchInterface $page,
    private readonly AdminContext $admin,
    private readonly MessengerInterface $messenger,
    private readonly PluginManagerInterface $components,
  ) {
  }

  /**
   * Adds the warnings of the module to the messages of a page of the admin.
   */
  public function warn(): void {
    $route = $this->page->getRouteName();
    if (
      !$this->admin->isAdminRoute($this->page->getRouteObject())
      || in_array($route, self::SILENT, TRUE)
      || !$this->account->hasPermission(self::PERMISSION)
    ) {
      return;
    }
    $judgement = $this->judgement->read();
    if ($judgement !== NULL) {
      $this->messenger->addWarning(new FormattableMarkup('@sentence <a href=":url" target="_blank" rel="noopener">@link</a>', [
        '@sentence' => $this->messages->judgement($judgement),
        ':url' => AppUrl::link($judgement->url, Campaign::NOTICE),
        '@link' => $this->t('Review the changes'),
      ]));
    }
    $notChecked = in_array($route, self::ABOUT_UPDATES, TRUE) ? $this->notChecked->message() : NULL;
    if ($notChecked !== NULL) {
      $this->messenger->addWarning($notChecked);
    }
  }

  /**
   * The item of the module in the toolbar, with a "1" while a check waits.
   *
   * @return array<string, mixed>
   *   The items of hook_toolbar().
   */
  public function toolbar(): array {
    $item = ['#cache' => self::cache()];
    if ($this->account->hasPermission(self::PERMISSION) && $this->deltaQa->extension()?->link->linked() !== NULL) {
      $item += [
        '#type' => 'toolbar_item',
        '#weight' => 100,
        '#attached' => ['library' => ['delta_qa/toolbar']],
        'tab' => [
          '#type' => 'link',
          '#title' => ['label' => ['#markup' => $this->t('Delta-QA')]] + $this->badge(),
          '#url' => Url::fromRoute('delta_qa.settings'),
          '#attributes' => ['class' => ['toolbar-item'], 'data-delta-qa-toolbar' => ''],
        ],
      ];
    }
    return ['delta_qa' => $item];
  }

  /**
   * The message of the navigation, while a check waits.
   *
   * @return array<string, mixed>
   *   The items of hook_navigation_content_top().
   */
  public function navigation(): array {
    $item = ['#cache' => self::cache()];
    if (
      $this->account->hasPermission(self::PERMISSION)
      && $this->judgement->read() !== NULL
      && $this->components->hasDefinition(self::NAVIGATION_MESSAGE)
    ) {
      $item += [
        '#theme' => 'navigation__messages',
        '#message_list' => [
          [
            '#type' => 'component',
            '#component' => self::NAVIGATION_MESSAGE,
            '#props' => [
              'type' => 'warning',
              'url' => Url::fromRoute('delta_qa.settings')->toString(TRUE)->getGeneratedUrl(),
              'content' => Messages::plain($this->t('Delta-QA: a check is waiting for your review.')),
            ],
          ],
        ],
      ];
    }
    return ['delta_qa' => $item];
  }

  /**
   * The "1" of the toolbar, and what a screen reader says in its place.
   *
   * @return array<string, mixed>
   *   Nothing when no check waits.
   */
  private function badge(): array {
    return $this->judgement->read() === NULL ? [] : [
      'badge' => [
        '#type' => 'html_tag',
        '#tag' => 'span',
        '#value' => '1',
        '#attributes' => ['class' => ['delta-qa-toolbar__badge'], 'aria-hidden' => 'true'],
        '#prefix' => ' ',
        '#suffix' => ' ',
      ],
      'spoken' => [
        '#type' => 'html_tag',
        '#tag' => 'span',
        '#value' => $this->t('A check is waiting for your review.'),
        '#attributes' => ['class' => ['visually-hidden']],
      ],
    ];
  }

  /**
   * What the toolbar and the navigation depend on.
   *
   * @return array{tags: list<string>, contexts: list<string>}
   *   The address among them: a copy of the site shows nothing of it.
   */
  private static function cache(): array {
    return ['tags' => [StateMemory::CACHE_TAG], 'contexts' => ['user.permissions', 'url.site']];
  }

}
