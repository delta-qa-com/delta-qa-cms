<?php

declare(strict_types=1);

namespace Drupal\delta_qa\Form;

use Drupal\Component\Render\FormattableMarkup;
use Drupal\Component\Render\MarkupInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\Core\Render\BubbleableMetadata;
use Drupal\Core\Url;
use Drupal\delta_qa\AppUrl;
use Drupal\delta_qa\CmsCore\Campaign;
use Drupal\delta_qa\CmsCore\Extension;
use Drupal\delta_qa\CmsCore\Link\LinkedSite;
use Drupal\delta_qa\CmsCore\Model\AutoVerify;
use Drupal\delta_qa\ConnectionWindow;
use Drupal\delta_qa\DeltaQa;
use Drupal\delta_qa\DrupalSite;
use Drupal\delta_qa\InstalledSoftware;
use Drupal\delta_qa\Messages;
use Drupal\delta_qa\OngoingUpdate;
use Drupal\delta_qa\ReturnAddressPolicy;
use Drupal\delta_qa\Troubles;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * The page of the module, in Configuration: Delta-QA.
 *
 * One gesture before the site is linked, "Connect to Delta-QA"; then the
 * site linked, the updates that check it and "Check now". The page never
 * calls Delta-QA while it loads: its script reads the state of the site once
 * it is shown.
 */
final class SettingsForm extends FormBase {

  /**
   * The updates that check the site, by what Delta-QA calls them.
   */
  private const BOXES = ['core', 'extensions', 'theme'];

  public function __construct(
    protected DeltaQa $deltaQa,
    protected DrupalSite $site,
    protected InstalledSoftware $software,
    protected OngoingUpdate $update,
    protected Troubles $troubles,
    protected Messages $messages,
  ) {
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self(
      $container->get('delta_qa.extension'),
      $container->get('delta_qa.site'),
      $container->get('delta_qa.software'),
      $container->get('delta_qa.ongoing_update'),
      $container->get('delta_qa.troubles'),
      $container->get('delta_qa.messages'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'delta_qa_settings';
  }

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   Its state.
   *
   * @return array<string, mixed>
   *   The form.
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['#attached'] = ['library' => ['delta_qa/admin']];
    $extension = $this->deltaQa->extension();
    if ($extension === NULL) {
      $form['stopped'] = $this->message(MessengerInterface::TYPE_ERROR, array_values($this->troubles->ofTheModule()));
      return $form;
    }
    $site = $extension->link->linked();
    if ($site !== NULL) {
      return $this->linked($form, $site, $extension);
    }
    $warnings = array_filter([
      $this->messages->unlinked($extension->link),
      $this->site->homeIsOpen() ? NULL : $this->messages->homeClosed(),
    ]);
    if ($warnings !== []) {
      $form['warnings'] = $this->message(MessengerInterface::TYPE_WARNING, array_values($warnings));
    }
    return $this->notLinked($form);
  }

  /**
   * Save configuration: the three boxes, written at Delta-QA.
   *
   * @param array<string, mixed> $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   Its state.
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $ticked = array_map(static fn (string $box): bool => (bool) $form_state->getValue(['boxes', $box]), self::BOXES);
    $this->attempt(
      static fn (Extension $extension) => $extension->link->setAutoVerify(new AutoVerify(...$ticked)),
      $this->t('The configuration options have been saved.'),
    );
  }

  /**
   * Check now: Delta-QA checks this site, whatever its boxes.
   *
   * @param array<string, mixed> $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   Its state.
   */
  public function checkNow(array &$form, FormStateInterface $form_state): void {
    if ($this->update->isInMaintenance()) {
      $this->messenger()->addError($this->messages->inMaintenance());
      return;
    }
    $this->attempt(
      static fn (Extension $extension) => $extension->updates->checkNow(),
      $this->t('Check started.'),
    );
  }

  /**
   * Asks something of Delta-QA, and says how it went.
   *
   * @param \Closure(\Drupal\delta_qa\CmsCore\Extension): void $what
   *   What is asked.
   * @param \Drupal\Component\Render\MarkupInterface $done
   *   What the page says once it is done.
   */
  private function attempt(\Closure $what, MarkupInterface $done): void {
    $extension = $this->deltaQa->extension();
    if ($extension === NULL) {
      // The page that comes back says why.
      return;
    }
    try {
      $what($extension);
      $this->messenger()->addStatus($done);
    }
    catch (\Throwable $failure) {
      $sentence = $this->messages->of($failure);
      // A link lost on this very call is said by the page that comes back.
      if ($this->messages->unlinked($extension->link) === NULL) {
        $this->messenger()->addError($sentence);
      }
    }
  }

  /**
   * The site is not linked: "Connect to Delta-QA".
   *
   * @param array<string, mixed> $form
   *   The form.
   *
   * @return array<string, mixed>
   *   The form.
   */
  private function notLinked(array $form): array {
    $form['intro'] = ['#markup' => '<p>' . $this->t('After each update, Delta-QA takes screenshots of the main pages of this site and shows you what changed.') . '</p>'];
    $form['link'] = [
      '#type' => 'details',
      '#title' => $this->t('Connect this site to Delta-QA'),
      '#open' => TRUE,
    ];
    $refusal = match (TRUE) {
      !ReturnAddressPolicy::accepts(ConnectionWindow::returnAddress()) => $this->messages->refusal(),
      $this->update->isInMaintenance() => $this->messages->inMaintenance(),
      default => NULL,
    };
    if ($refusal !== NULL) {
      $form['link']['refused'] = ['#markup' => '<p class="delta-qa__refused">' . $refusal . '</p>'];
      return $form;
    }
    $form['link']['help'] = ['#markup' => '<p>' . $this->t('A window opens: sign in, or create your free account. No key to copy.') . '</p>'];
    $form['link']['address'] = [
      '#markup' => '<p>' . $this->t('Delta-QA will check the site visitors open at @address. If this is not the address of your site, open this page at the right address first.', [
        '@address' => $this->site->url(),
      ]) . '</p>',
    ];
    $form['link']['connect'] = [
      '#type' => 'link',
      '#title' => $this->t('Connect to Delta-QA'),
      '#url' => Url::fromRoute('delta_qa.connect'),
      '#attributes' => ['class' => ['button', 'button--primary'], 'data-delta-qa-connect' => ''],
    ];
    return $form;
  }

  /**
   * The site is linked: its state, the updates that check it, "Check now".
   *
   * @param array<string, mixed> $form
   *   The form.
   * @param \Drupal\delta_qa\CmsCore\Link\LinkedSite $site
   *   The site at Delta-QA.
   * @param \Drupal\delta_qa\CmsCore\Extension $extension
   *   What the module does there.
   *
   * @return array<string, mixed>
   *   The form.
   */
  private function linked(array $form, LinkedSite $site, Extension $extension): array {
    $connect = Url::fromRoute('delta_qa.connect')->toString(TRUE);
    $form['linked'] = $this->message(MessengerInterface::TYPE_STATUS, [
      new FormattableMarkup('@sentence <a href=":sites" target="_blank" rel="noopener">@see</a> | <a href=":connect" data-delta-qa-connect>@again</a>', [
        '@sentence' => $this->t('This site is connected to Delta-QA: @site.', [
          '@site' => new FormattableMarkup('<b>@host</b>', ['@host' => (string) parse_url($site->url, PHP_URL_HOST)]),
        ]),
        ':sites' => AppUrl::link(AppUrl::sites(), Campaign::SEE_SITE),
        '@see' => $this->t('See in Delta-QA'),
        ':connect' => $connect->getGeneratedUrl(),
        '@again' => $this->t('Connect with another account'),
      ]),
    ]);
    $connect->applyTo($form['linked']);
    foreach ($this->troubles->ofTheUpdates($extension->updates) as $type => $sentences) {
      $form['trouble_' . $type] = $this->message($type, $sentences);
    }
    $form['without_script'] = [
      '#type' => 'html_tag',
      '#tag' => 'noscript',
      'needed' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('This page needs JavaScript to show the state of your site and to save your choices. Turn it on in your browser, then reload this page.'),
      ],
    ];
    $form['status'] = $this->place(['class' => ['delta-qa__status', 'js-show'], 'aria-live' => 'polite'], [
      'data-delta-qa-status' => 'delta_qa.status',
      'data-delta-qa-connect-address' => 'delta_qa.connect',
    ], $this->t('Reading the state of your site…'));
    $form['photo'] = $this->place(['class' => ['delta-qa__photo']], ['data-delta-qa-photo' => 'delta_qa.photo']);
    $form['auto_status'] = $this->place(['class' => ['delta-qa__auto-status']]);
    $how = $this->t('However the update is made: in the admin, with Composer, or by the Automatic Updates module. The check starts at the next cron run.');
    $withoutVersion = $this->software->withoutVersion();
    // The boxes are disabled in the page only, until Delta-QA says how they
    // are: the form receives them once the script enables them.
    $form['boxes'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Check the site after updates of'),
      '#tree' => TRUE,
      '#attributes' => ['data-delta-qa-boxes' => '', 'disabled' => 'disabled'],
      '#description' => $withoutVersion === [] ? $how : Messages::said($how, $this->messages->withoutVersion($withoutVersion)),
    ];
    foreach (self::BOXES as $box) {
      $form['boxes'][$box] = [
        '#type' => 'checkbox',
        '#title' => $this->label($box),
        '#default_value' => TRUE,
        '#attributes' => ['data-delta-qa-box' => $box],
      ];
    }
    $form['now'] = [
      '#type' => 'item',
      '#title' => $this->t('Without waiting for an update'),
      '#description' => $this->t('Takes new screenshots of your pages now. Also available in Delta-QA.'),
      'check' => [
        '#type' => 'submit',
        '#value' => $this->t('Check now'),
        '#name' => 'check_now',
        '#submit' => ['::checkNow'],
      ],
    ];
    $form['actions'] = [
      '#type' => 'actions',
      'submit' => [
        '#type' => 'submit',
        '#value' => $this->t('Save configuration'),
        '#button_type' => 'primary',
        '#attributes' => ['data-delta-qa-save' => '', 'disabled' => 'disabled'],
      ],
    ];
    $form['#attached'] = [
      'library' => ['delta_qa/admin'],
      'drupalSettings' => [
        'deltaQa' => [
          'unread' => (string) $this->t('The state of your site could not be read. Reload this page.'),
          'boxes' => array_map(fn (string $box): string => (string) $this->label($box), array_combine(self::BOXES, self::BOXES)),
          'autoVerifyOn' => (string) $this->t('Your site is checked after updates of: @updates.'),
          'autoVerifyOff' => (string) $this->t('Automatic checks are off. You can still use "Check now".'),
        ],
      ],
    ];
    return $form;
  }

  /**
   * A paragraph the script of the page fills, and the addresses it asks.
   *
   * Each address carries a CSRF token, that Drupal writes in the HTML of the
   * page only, in place of a placeholder: elsewhere — the settings of the
   * scripts, the answers they read — the placeholder would stay.
   *
   * @param array<string, mixed> $attributes
   *   The attributes of the paragraph.
   * @param array<string, string> $routes
   *   The routes, by the attribute that gives their address.
   * @param \Drupal\Component\Render\MarkupInterface|string $meanwhile
   *   What it says until the script fills it.
   *
   * @return array<array-key, mixed>
   *   The paragraph.
   */
  private function place(array $attributes, array $routes = [], MarkupInterface|string $meanwhile = ''): array {
    $cache = new BubbleableMetadata();
    foreach ($routes as $attribute => $route) {
      $url = Url::fromRoute($route)->toString(TRUE);
      $attributes[$attribute] = $url->getGeneratedUrl();
      $cache = $cache->merge($url);
    }
    $place = ['#type' => 'html_tag', '#tag' => 'p', '#value' => $meanwhile, '#attributes' => $attributes];
    $cache->applyTo($place);
    return $place;
  }

  /**
   * The updates a box is about.
   */
  private function label(string $box): MarkupInterface {
    return match ($box) {
      'core' => $this->t('Drupal'),
      'extensions' => $this->t('Modules'),
      'theme' => $this->t('Theme'),
      default => throw new \LogicException('There is no box ' . $box),
    };
  }

  /**
   * Messages as Drupal draws its own, that stay where they are in the page.
   *
   * @param string $type
   *   The type of message, one of MessengerInterface::TYPE_*.
   * @param list<\Drupal\Component\Render\MarkupInterface> $sentences
   *   What they say.
   *
   * @return array<string, mixed>
   *   The messages.
   */
  private function message(string $type, array $sentences): array {
    return [
      '#theme' => 'status_messages',
      '#message_list' => [$type => $sentences],
      '#status_headings' => [
        MessengerInterface::TYPE_STATUS => $this->t('Status message'),
        MessengerInterface::TYPE_WARNING => $this->t('Warning message'),
        MessengerInterface::TYPE_ERROR => $this->t('Error message'),
      ],
    ];
  }

}
