<?php

declare(strict_types=1);

namespace Drupal\delta_qa;

use Drupal\Component\Render\FormattableMarkup;
use Drupal\Component\Render\MarkupInterface;
use Drupal\Core\Extension\Requirement\RequirementSeverity;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Drupal\delta_qa\CmsCore\Extension;

/**
 * The line of the module in the status report of Drupal.
 */
final class StatusReport {

  use StringTranslationTrait;

  // As Drupal numbers them, from REQUIREMENT_INFO to REQUIREMENT_ERROR.
  private const INFO = -1;

  private const OK = 0;

  private const WARNING = 1;

  private const ERROR = 2;

  public function __construct(
    private readonly DeltaQa $deltaQa,
    private readonly Troubles $troubles,
    private readonly Messages $messages,
  ) {
  }

  /**
   * What hook_runtime_requirements() answers.
   *
   * @return array<string, array<string, mixed>>
   *   The line of the module.
   */
  public function requirements(): array {
    $extension = $this->deltaQa->extension();
    if ($extension === NULL) {
      return $this->line($this->t('Not connected'), self::ERROR, Messages::said(...array_values($this->troubles->ofTheModule())));
    }
    if ($extension->link->linked() !== NULL) {
      return $this->connected($extension);
    }
    $unlinked = $this->messages->unlinked($extension->link);
    return $this->line(
      $this->t('Not connected'),
      $unlinked === NULL ? self::INFO : self::WARNING,
      $unlinked ?? $this->t('This site is not connected to Delta-QA yet.'),
      $this->t('Connect to Delta-QA'),
    );
  }

  /**
   * The line of a connected site: whatever keeps it from being checked.
   *
   * @return array<string, array<string, mixed>>
   *   The line of the module.
   */
  private function connected(Extension $extension): array {
    $troubles = $this->troubles->ofTheUpdates($extension->updates);
    $failed = $extension->link->failedCheck();
    $sentences = array_merge(...array_values($troubles));
    if ($failed !== NULL) {
      $sentences[] = $this->messages->failedCheck($failed->code, $failed->ticket);
    }
    return $sentences === []
      ? $this->line($this->t('Connected'), self::OK)
      : $this->line(
        $this->t('Connected'),
        isset($troubles[MessengerInterface::TYPE_ERROR]) ? self::ERROR : self::WARNING,
        Messages::said(...$sentences),
        $this->t('Open the Delta-QA page'),
      );
  }

  /**
   * The line of the module.
   *
   * @param \Drupal\Component\Render\MarkupInterface $value
   *   Whether the site is connected.
   * @param int $severity
   *   How serious what it says is.
   * @param \Drupal\Component\Render\MarkupInterface|null $sentence
   *   What it says; NULL when there is nothing to say.
   * @param \Drupal\Component\Render\MarkupInterface|null $link
   *   What a person does on the page of the module; NULL for nothing.
   *
   * @return array<string, array<string, mixed>>
   *   As hook_runtime_requirements() wants it.
   */
  private function line(MarkupInterface $value, int $severity, ?MarkupInterface $sentence = NULL, ?MarkupInterface $link = NULL): array {
    $description = $sentence === NULL || $link === NULL ? $sentence : new FormattableMarkup('@sentence <a href=":url">@link</a>', [
      '@sentence' => $sentence,
      ':url' => Url::fromRoute('delta_qa.settings')->toString(TRUE)->getGeneratedUrl(),
      '@link' => $link,
    ]);
    return [
      'delta_qa' => [
        'title' => $this->t('Delta-QA Safe Updates'),
        'value' => $value,
        // An enumeration since Drupal 11.2.
        'severity' => enum_exists(RequirementSeverity::class) ? RequirementSeverity::from($severity) : $severity,
      ] + ($description === NULL ? [] : ['description' => $description]),
    ];
  }

}
