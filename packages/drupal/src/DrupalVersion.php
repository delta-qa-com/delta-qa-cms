<?php

declare(strict_types=1);

namespace Drupal\delta_qa;

/**
 * The version of Drupal, as its files say it.
 *
 * The one in memory, \Drupal::VERSION, is the one this process started with:
 * an update may have replaced the files since.
 */
final class DrupalVersion {

  public function __construct(private readonly string $root) {
  }

  /**
   * The version the files say now.
   *
   * @return string|null
   *   NULL while an update is replacing them.
   */
  public function onDisk(): ?string {
    $file = $this->root . '/core/lib/Drupal.php';
    $code = is_readable($file) ? (string) file_get_contents($file) : '';
    return preg_match("/const VERSION = '([^']+)'/", $code, $found) === 1 ? $found[1] : NULL;
  }

}
