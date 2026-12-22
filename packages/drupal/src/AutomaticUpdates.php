<?php

declare(strict_types=1);

namespace Drupal\delta_qa;

use Drupal\Core\State\StateInterface;

/**
 * The version of Drupal its Automatic Updates module installed by itself.
 *
 * Delta-QA writes to the owner of the site for such an update only: no one was
 * in the admin to see what changed. Drupal itself is all that module updates
 * unattended. What is noted is the version: an update a person makes later
 * brings another one. A person may install the same one too, once another one
 * took its place: it is forgotten then.
 */
final class AutomaticUpdates {

  public const KEY = 'delta_qa.automatic';

  public function __construct(
    private readonly StateInterface $state,
    private readonly DrupalVersion $drupal,
  ) {
  }

  /**
   * Notes the version just installed: its files are in place.
   */
  public function note(): void {
    $this->state->set(self::KEY, $this->drupal->onDisk());
  }

  /**
   * Whether no person installed this version of Drupal, the one of its files.
   */
  public function brought(string $version): bool {
    $noted = $this->state->get(self::KEY);
    if ($noted !== NULL && $noted !== $version) {
      $this->state->delete(self::KEY);
    }
    return $noted === $version;
  }

}
