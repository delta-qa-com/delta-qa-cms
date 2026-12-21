<?php

declare(strict_types=1);

namespace Drupal\delta_qa\Form;

use Drupal\delta_qa\CmsCore\Campaign;
use Drupal\delta_qa\CmsCore\Model\AutoVerify;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\delta_qa\AppUrl;
use Drupal\delta_qa\Linking;
use Drupal\delta_qa\Messages;
use Drupal\delta_qa\ReturnAddressPolicy;
use Drupal\delta_qa\UpdateDelivery;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * The page of the module, in Configuration: Delta-QA.
 *
 * One gesture before the site is linked, « Connect to Delta-QA »; then the
 * site linked, the state of its last verification, the three boxes and
 * « Check now ». The page never calls Delta-QA while it loads: the boxes wait,
 * disabled, until its script read how Delta-QA keeps them.
 */
final class SettingsForm extends FormBase {

  public function __construct(
    protected Linking $linking,
    protected UpdateDelivery $delivery,
    protected Messages $messages,
  ) {
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self(
      $container->get('delta_qa.linking'),
      $container->get('delta_qa.update_delivery'),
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
    $form['#cache'] = ['max-age' => 0];
    $form['#attached'] = ['library' => ['delta_qa/admin']];
    $site = $this->linking->linkedSite();
    if ($site === NULL && $this->linking->unlinkedByDeltaQa()) {
      $form['unlinked'] = $this->message('warning', $this->messages->unlinked());
    }
    if ($site === NULL) {
      return $this->connect($form);
    }
    return $this->linked($form, $site['url']);
  }

  /**
   * The site is not linked: « Connect to Delta-QA ».
   *
   * @param array<string, mixed> $form
   *   The form.
   *
   * @return array<string, mixed>
   *   The form.
   */
  private function connect(array $form): array {
    $form['intro'] = ['#markup' => '<p>' . $this->t('After each update, Delta-QA takes screenshots of the main pages of this site and shows you what changed.') . '</p>'];
    $form['link'] = [
      '#type' => 'details',
      '#title' => $this->t('Connect this site to Delta-QA'),
      '#open' => TRUE,
      'help' => ['#markup' => '<p>' . $this->t('A window opens: sign in, or create your free account. No key to copy.') . '</p>'],
    ];
    if (ReturnAddressPolicy::accepts(Linking::returnAddress())) {
      $form['link']['connect'] = [
        '#type' => 'link',
        '#title' => $this->t('Connect to Delta-QA'),
        '#url' => Url::fromRoute('delta_qa.connect'),
        '#attributes' => ['class' => ['button', 'button--primary'], 'data-delta-qa-connect' => ''],
      ];
    }
    else {
      $form['link']['refused'] = ['#markup' => '<p class="delta-qa__refused">' . $this->messages->refusal() . '</p>'];
    }
    return $form;
  }

  /**
   * The site is linked: its state, its boxes, « Check now ».
   *
   * @param array<string, mixed> $form
   *   The form.
   * @param string $url
   *   The address of the site.
   *
   * @return array<string, mixed>
   *   The form.
   */
  private function linked(array $form, string $url): array {
    $form['linked'] = $this->message('status', $this->t('This site is connected to Delta-QA: <b>@site</b>. <a href=":sites" target="_blank" rel="noopener">See in Delta-QA</a>', [
      '@site' => (string) parse_url($url, PHP_URL_HOST),
      ':sites' => AppUrl::campaign()->link(AppUrl::sites(), Campaign::SEE_SITE),
    ]));
    $failure = $this->delivery->failure();
    if ($failure !== NULL) {
      $form['failure'] = $this->message('error', $this->t('Your site was not checked after the update @update. Reason: @reason To check it now, choose "Check now".', [
        '@update' => $failure['update'],
        '@reason' => $failure['reason'],
      ]));
    }
    // The addresses the script reads carry a CSRF token: Drupal writes it in
    // the HTML of the page only, where it replaces the placeholder of each
    // address once the page is rendered. In the settings of the scripts, the
    // placeholder would stay, and the route would refuse it.
    $status = Url::fromRoute('delta_qa.status')->toString(TRUE);
    $photo = Url::fromRoute('delta_qa.photo')->toString(TRUE);
    $form['status'] = [
      '#type' => 'html_tag',
      '#tag' => 'p',
      '#value' => '',
      '#attributes' => [
        'class' => ['delta-qa__status'],
        'data-delta-qa-status' => $status->getGeneratedUrl(),
        'data-delta-qa-photo' => $photo->getGeneratedUrl(),
        'aria-live' => 'polite',
      ],
    ];
    $status->merge($photo)->applyTo($form['status']);
    $form['auto_status'] = [
      '#type' => 'html_tag',
      '#tag' => 'p',
      '#value' => '',
      '#attributes' => ['data-delta-qa-auto-status' => ''],
    ];
    // The boxes are disabled in the page only, until Delta-QA says how they
    // are: the form receives them once the script enables them.
    $form['boxes'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Check the site after updates of'),
      '#tree' => TRUE,
      '#attributes' => ['data-delta-qa-boxes' => '', 'disabled' => 'disabled'],
      '#description' => $this->t('Including the updates the Automatic Updates module installs on its own, and those made with Composer, seen at the next cron run.'),
    ];
    foreach ($this->boxes() as $box => $label) {
      $form['boxes'][$box] = [
        '#type' => 'checkbox',
        '#title' => $label,
        '#default_value' => TRUE,
        '#attributes' => ['data-delta-qa-box' => $box],
      ];
    }
    $form['now'] = [
      '#type' => 'item',
      '#title' => $this->t('Without waiting for an update'),
      '#description' => $this->t('Takes new screenshots of your pages now. Also available in Delta-QA.'),
      'verify' => [
        '#type' => 'submit',
        '#value' => $this->t('Check now'),
        '#name' => 'verify_now',
        '#submit' => ['::verifyNow'],
        '#limit_validation_errors' => [],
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
    $form['#attached'] = ['library' => ['delta_qa/admin'], 'drupalSettings' => []];
    $form['#attached']['drupalSettings']['deltaQa'] = [
      'unreachable' => (string) $this->t('Delta-QA could not be reached. Your site is not affected: try again in a few minutes.'),
      'boxes' => array_map('strval', $this->boxes()),
      'autoVerifyOn' => (string) $this->t('Your site is checked after updates of: @updates.'),
      'autoVerifyOff' => (string) $this->t('Automatic checks are off. You can still use "Check now".'),
    ];
    return $form;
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
    $ticked = static fn (string $box): bool => (bool) $form_state->getValue(['boxes', $box]);
    try {
      $this->linking->setAutoVerify(new AutoVerify($ticked('core'), $ticked('extensions'), $ticked('theme')));
    }
    catch (\Throwable $failure) {
      $this->messenger()->addError($this->messages->of($failure));
      return;
    }
    $this->messenger()->addStatus($this->t('The configuration options have been saved.'));
  }

  /**
   * Verify now: Delta-QA verifies this site, whatever its boxes.
   *
   * @param array<string, mixed> $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   Its state.
   */
  public function verifyNow(array &$form, FormStateInterface $form_state): void {
    try {
      $this->linking->verifyNow();
    }
    catch (\Throwable $failure) {
      $this->messenger()->addError($this->messages->of($failure));
      return;
    }
    // The verification covers an update that could not be said.
    $this->delivery->forgetFailure();
    $this->messenger()->addStatus($this->t('Check started: Delta-QA is taking screenshots of your pages. The result appears here and in Delta-QA in a few minutes.'));
  }

  /**
   * Each box, by the updates it names.
   *
   * @return array{core: \Drupal\Core\StringTranslation\TranslatableMarkup, extensions: \Drupal\Core\StringTranslation\TranslatableMarkup, theme: \Drupal\Core\StringTranslation\TranslatableMarkup}
   *   The label of each box.
   */
  private function boxes(): array {
    return [
      'core' => $this->t('Drupal'),
      'extensions' => $this->t('Modules'),
      'theme' => $this->t('Theme'),
    ];
  }

  /**
   * A message of Drupal, drawn in the page.
   *
   * @return array<string, mixed>
   *   The message.
   */
  private function message(string $type, mixed $message): array {
    return [
      '#theme' => 'status_messages',
      '#message_list' => [$type => [$message]],
      '#status_headings' => [
        'status' => $this->t('Status message'),
        'warning' => $this->t('Warning message'),
        'error' => $this->t('Error message'),
      ],
    ];
  }

}
