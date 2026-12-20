<?php

declare(strict_types=1);

namespace Drupal\delta_qa;

use Drupal\Core\Extension\ExtensionList;
use Drupal\Core\Extension\InfoParserInterface;

/**
 * The versions of Drupal, of its modules and themes, read from their files.
 *
 * The info files are read from the disk, not from the caches of Drupal: an
 * update made by Composer is seen before the caches are rebuilt. The modules
 * and themes of Drupal itself move with Drupal; a module without version, one
 * written for this site, is not followed.
 */
final class InstalledSoftware implements SoftwareInventoryInterface {

  public function __construct(
    private readonly ExtensionList $modules,
    private readonly ExtensionList $themes,
    private readonly InfoParserInterface $infoParser,
    private readonly string $root,
  ) {
  }

  /**
   * {@inheritdoc}
   */
  public function current(): array {
    return [
      'core' => ['drupal' => ['name' => 'Drupal', 'version' => \Drupal::VERSION]],
      'module' => $this->versions($this->modules),
      'theme' => $this->versions($this->themes),
    ];
  }

  /**
   * The installed extensions of a list that are not part of Drupal.
   *
   * @return array<string, array{name: string, version: string}>
   *   Each by its machine name.
   *
   * @throws \Drupal\Core\Extension\InfoParserException
   *   When an info file cannot be read.
   */
  private function versions(ExtensionList $list): array {
    $versions = [];
    foreach (array_keys($list->getAllInstalledInfo()) as $name) {
      $pathname = $list->getPathname((string) $name);
      if (str_starts_with($pathname, 'core/')) {
        continue;
      }
      $info = $this->infoParser->parse($this->root . '/' . $pathname);
      $version = $info['version'] ?? NULL;
      if (!is_string($version) || $version === '') {
        continue;
      }
      $label = $info['name'] ?? NULL;
      $versions[(string) $name] = [
        'name' => is_string($label) && $label !== '' ? $label : (string) $name,
        'version' => $version,
      ];
    }
    ksort($versions);
    return $versions;
  }

}
