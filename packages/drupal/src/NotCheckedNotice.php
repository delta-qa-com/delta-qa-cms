<?php

declare(strict_types=1);

namespace Drupal\delta_qa;

use Drupal\Component\Render\MarkupInterface;
use Drupal\Core\Link;
use Drupal\Core\Render\RendererInterface;
use Drupal\Core\Routing\RedirectDestinationInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\user\UserDataInterface;

/**
 * Says, where the site is updated, that it is not checked, and why.
 *
 * Whoever counts on Delta-QA must learn it before the next update. One reason
 * at a time: the first that holds and that this person has not hidden. It
 * leaves by itself once that reason is gone.
 */
final class NotCheckedNotice {

  use StringTranslationTrait;

  private const MODULE = 'delta_qa';

  /**
   * The reasons a person has hidden, among the data Drupal keeps of them.
   */
  private const HIDDEN = 'hidden_reasons';

  /**
   * How many of them are kept, the latest: none tells that it is over.
   *
   * A reason that does not hold here may hold at another address of the site.
   */
  private const KEPT = 20;

  public function __construct(
    private readonly DeltaQa $deltaQa,
    private readonly Troubles $troubles,
    private readonly AccountInterface $account,
    private readonly UserDataInterface $userData,
    private readonly RedirectDestinationInterface $destination,
    private readonly RendererInterface $renderer,
  ) {
  }

  /**
   * What the page says to this person.
   *
   * @return \Drupal\Component\Render\MarkupInterface|null
   *   NULL when the site is checked, never was, or when this person knows.
   */
  public function message(): ?MarkupInterface {
    $extension = $this->deltaQa->extension();
    if ($extension !== NULL) {
      $this->obstaclesAreOver();
    }
    $reasons = array_diff_key($this->troubles->reasons(), array_flip($this->hidden()));
    $reason = array_key_first($reasons);
    if ($reason === NULL) {
      return NULL;
    }
    $connects = $extension !== NULL && $extension->link->linked() === NULL;
    $message = [
      '#type' => 'inline_template',
      '#template' => '{{ sentence }} {{ page }} | {{ hide }}',
      '#context' => [
        'sentence' => $reasons[$reason],
        'page' => Link::createFromRoute($connects ? $this->t('Connect to Delta-QA') : $this->t('Open the Delta-QA page'), 'delta_qa.settings')->toRenderable(),
        'hide' => Link::createFromRoute($this->t('Hide this message'), 'delta_qa.hide_notice', ['reason' => $reason] + $this->destination->getAsArray())->toRenderable(),
      ],
    ];
    // Drawn whole here: a message of Drupal keeps a text, not the token its
    // link needs.
    return $this->renderer->renderInIsolation($message);
  }

  /**
   * This person knows this reason: it is not said again while it holds.
   */
  public function hide(string $reason): void {
    if (isset($this->troubles->reasons()[$reason])) {
      $this->keep(array_slice([...array_diff($this->hidden(), [$reason]), $reason], -self::KEPT));
    }
  }

  /**
   * The module works: what stopped it is said again if it comes back.
   *
   * An obstacle has no date, that would tell it from the same one come back.
   */
  private function obstaclesAreOver(): void {
    $hidden = $this->hidden();
    $others = array_diff($hidden, array_column(Obstacle::cases(), 'value'));
    if ($others !== $hidden) {
      $this->keep($others);
    }
  }

  /**
   * Keeps the reasons this person has hidden.
   *
   * @param array<array-key, string> $reasons
   *   Their names.
   */
  private function keep(array $reasons): void {
    $this->userData->set(self::MODULE, (int) $this->account->id(), self::HIDDEN, array_values($reasons));
  }

  /**
   * The reasons this person has hidden.
   *
   * @return list<string>
   *   Their names.
   */
  private function hidden(): array {
    $hidden = $this->userData->get(self::MODULE, (int) $this->account->id(), self::HIDDEN);
    return is_array($hidden) ? array_values(array_filter($hidden, is_string(...))) : [];
  }

}
