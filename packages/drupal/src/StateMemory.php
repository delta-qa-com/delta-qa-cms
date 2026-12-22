<?php

declare(strict_types=1);

namespace Drupal\delta_qa;

use Drupal\Core\Cache\CacheTagsInvalidatorInterface;
use Drupal\Core\State\StateInterface;
use Drupal\delta_qa\CmsCore\Link\Kept;
use Drupal\delta_qa\CmsCore\Link\MemoryInterface;

/**
 * What the module remembers, in the state of Drupal.
 *
 * The state, not the configuration: the configuration is exported, put in
 * version control and imported on other copies of the site.
 */
final class StateMemory implements MemoryInterface {

  /**
   * What the toolbar and the navigation show depends on.
   */
  public const CACHE_TAG = 'delta_qa';

  /**
   * What changes them.
   */
  private const SHOWN = [Kept::Site, Kept::Judgement];

  public function __construct(
    private readonly StateInterface $state,
    private readonly CacheTagsInvalidatorInterface $tags,
  ) {
  }

  /**
   * {@inheritdoc}
   */
  public function read(Kept $what): ?array {
    $kept = $this->state->get(self::key($what));
    return is_array($kept) ? $kept : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function refresh(): void {
    $this->state->resetCache();
  }

  /**
   * {@inheritdoc}
   */
  public function write(Kept $what, array $value): void {
    $this->state->set(self::key($what), $value);
    $this->hasChanged($what);
  }

  /**
   * {@inheritdoc}
   */
  public function forget(Kept $what): void {
    $this->state->delete(self::key($what));
    $this->hasChanged($what);
  }

  /**
   * The key of the state a value is kept under.
   */
  private static function key(Kept $what): string {
    return 'delta_qa.' . $what->value;
  }

  /**
   * Drops the toolbar and the navigation bar drawn before a change.
   */
  private function hasChanged(Kept $what): void {
    if (in_array($what, self::SHOWN, TRUE)) {
      $this->tags->invalidateTags([self::CACHE_TAG]);
    }
  }

}
