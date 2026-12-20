<?php

declare(strict_types=1);

namespace Drupal\Tests\delta_qa\Support;

use Drupal\delta_qa\SoftwareInventoryInterface;

/**
 * The software of a site, as the test sets it.
 */
final class FakeSoftware implements SoftwareInventoryInterface {

  /**
   * The versions, by kind.
   *
   * @var array{core: array<string, array{name: string, version: string}>, module: array<string, array{name: string, version: string}>, theme: array<string, array{name: string, version: string}>}
   */
  public array $versions = [
    'core' => ['drupal' => ['name' => 'Drupal', 'version' => '11.5.0']],
    'module' => ['token' => ['name' => 'Token', 'version' => '8.x-1.17']],
    'theme' => ['gin' => ['name' => 'Gin', 'version' => '5.0.1']],
  ];

  /**
   * {@inheritdoc}
   */
  public function current(): array {
    return $this->versions;
  }

}
