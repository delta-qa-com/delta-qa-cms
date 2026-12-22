<?php

declare(strict_types=1);

namespace Drupal\delta_qa;

use Drupal\Component\Serialization\Exception\InvalidDataTypeException;
use Drupal\Component\Serialization\Yaml;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Extension\Extension;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Extension\ThemeHandlerInterface;
use Drupal\delta_qa\CmsCore\Model\UpdateKind;
use Drupal\delta_qa\CmsCore\Updates\Software;
use Drupal\delta_qa\CmsCore\Updates\SoftwareInventoryInterface;

/**
 * Drupal, its modules and its themes, by what their files say now.
 *
 * The files are read, not the caches of Drupal: an update made with Composer
 * is seen before the caches are rebuilt. The modules and the themes of Drupal
 * itself move with it. The modules of one project are updated together: they
 * are one piece of software, under the name of its main module.
 */
final class InstalledSoftware implements SoftwareInventoryInterface {

  public function __construct(
    private readonly ModuleHandlerInterface $modules,
    private readonly ThemeHandlerInterface $themes,
    private readonly ConfigFactoryInterface $config,
    private readonly DrupalVersion $drupal,
    private readonly AutomaticUpdates $automatic,
    private readonly OngoingUpdate $update,
    private readonly string $root,
  ) {
  }

  /**
   * {@inheritdoc}
   *
   * No version is given in the middle of an update: it is told once, over.
   */
  public function installed(): array {
    $installed = [$this->drupal()];
    foreach ($this->projects() as [$kind, $key, $info]) {
      $installed[] = self::software($kind, $key, $info);
    }
    return !$this->update->isUnderWay() ? $installed : array_map(
      static fn (Software $software): Software => new Software($software->kind, $software->key, $software->name, NULL),
      $installed,
    );
  }

  /**
   * The modules and the themes whose files give no version.
   *
   * Most often the site's own: no update of theirs can be seen.
   *
   * @return list<string>
   *   Their names; none in the middle of an update.
   */
  public function withoutVersion(): array {
    $names = [];
    foreach ($this->update->isUnderWay() ? [] : $this->projects() as [$kind, $key, $info]) {
      $software = self::software($kind, $key, $info);
      // A file that says nothing at all is being replaced.
      if ($info !== [] && $software->version === NULL) {
        $names[] = $software->name;
      }
    }
    return $names;
  }

  /**
   * Drupal itself.
   */
  private function drupal(): Software {
    $version = $this->drupal->onDisk();
    // This process still runs the code the files replaced: so may the pages.
    if ($version !== \Drupal::VERSION) {
      $version = NULL;
    }
    return new Software(UpdateKind::Core, 'drupal', 'Drupal', $version, TRUE, $version !== NULL && $this->automatic->brought($version));
  }

  /**
   * The themes a visitor may see: not the one of the admin.
   *
   * @return array<\Drupal\Core\Extension\Extension>
   *   Each of them.
   */
  private function themesOfThePages(): array {
    $themes = $this->themes->listInfo();
    $chosen = $this->config->get('system.theme');
    $admin = $chosen->get('admin');
    if (is_string($admin) && $admin !== $chosen->get('default')) {
      unset($themes[$admin]);
    }
    return $themes;
  }

  /**
   * The projects of the modules and of the themes that are not part of Drupal.
   *
   * @return list<array{\Drupal\delta_qa\CmsCore\Model\UpdateKind, string, array<array-key, mixed>}>
   *   Of each: what Delta-QA calls it, the machine name of its main extension,
   *   and what the info file of that one says.
   */
  private function projects(): array {
    $projects = [];
    foreach ([
      [UpdateKind::Extension, 'module', $this->modules->getModuleList()],
      [UpdateKind::Theme, 'theme', $this->themesOfThePages()],
    ] as [$kind, $type, $extensions]) {
      foreach ($this->byProject($type, $extensions) as $project => $infos) {
        // The machine name of an extension, so that a project is still known
        // while an update replaces the file that names it.
        $main = isset($infos[$project]) ? (string) $project : (string) array_key_first($infos);
        $projects[] = [$kind, $main, $infos[$main]];
      }
    }
    return $projects;
  }

  /**
   * What the info files of these extensions say, those of Drupal left out.
   *
   * @param 'module'|'theme' $type
   *   What Drupal calls them.
   * @param array<\Drupal\Core\Extension\Extension> $extensions
   *   The extensions, by their machine name.
   *
   * @return array<array-key, non-empty-array<array-key, array<array-key, mixed>>>
   *   By the name of their project, then by the one of the extension.
   */
  private function byProject(string $type, array $extensions): array {
    ksort($extensions);
    $projects = [];
    foreach ($extensions as $extension) {
      if (!str_starts_with($extension->getPathname(), 'core/')) {
        $name = $extension->getName();
        $info = $this->info($extension, $type);
        $project = $info['project'] ?? NULL;
        $projects[is_string($project) ? $project : $name][$name] = $info;
      }
    }
    return $projects;
  }

  /**
   * A project, by what the info file of its main extension says.
   *
   * @param \Drupal\delta_qa\CmsCore\Model\UpdateKind $kind
   *   What Delta-QA calls it.
   * @param string $key
   *   The machine name of its main extension.
   * @param array<array-key, mixed> $info
   *   What the file says.
   */
  private static function software(UpdateKind $kind, string $key, array $info): Software {
    $name = $info['name'] ?? NULL;
    $version = $info['version'] ?? NULL;
    // Written without quotes, "1.4" is a number.
    $written = is_string($version) || is_int($version) || is_float($version);
    return new Software($kind, $key, is_string($name) ? $name : '', $written ? (string) $version : NULL);
  }

  /**
   * What the info file of an extension says now.
   *
   * @return array<array-key, mixed>
   *   Nothing while an update replaces it.
   */
  private function info(Extension $extension, string $type): array {
    $file = $this->root . '/' . $extension->getPathname();
    try {
      $info = is_readable($file) ? Yaml::decode((string) file_get_contents($file)) : NULL;
    }
    catch (InvalidDataTypeException) {
      $info = NULL;
    }
    if (!is_array($info)) {
      return [];
    }
    // "version: VERSION" is the one of Drupal: only its own extensions are
    // meant to say so.
    if (($info['version'] ?? NULL) === 'VERSION') {
      unset($info['version']);
    }
    if (!isset($info['version'])) {
      // Installed from a repository: a module such as Git Deploy or Composer
      // Deploy may know the version.
      $altered = clone $extension;
      $this->modules->alter('system_info', $info, $altered, $type);
    }
    return is_array($info) ? $info : [];
  }

}
