<?php

declare(strict_types=1);

namespace Drupal\Tests\delta_qa\Support;

use Drupal\Component\Serialization\Yaml;

/**
 * The files of GoodDeal that say its versions, as an update leaves them.
 */
final class SiteFiles {

  public function __construct(private readonly string $root) {
  }

  /**
   * The files of Drupal say this.
   */
  public function drupal(string $code): void {
    $this->write('core/lib/Drupal.php', $code);
  }

  /**
   * The info file of a module or a theme says this.
   *
   * @param string $path
   *   The file, from the root of the site.
   * @param array<string, string|float> $info
   *   What it says.
   */
  public function extension(string $path, array $info): void {
    $this->write($path, Yaml::encode($info));
  }

  /**
   * An update removed this file, and has not written the new one yet.
   */
  public function remove(string $path): void {
    unlink($this->root . '/' . $path);
  }

  /**
   * An update is writing this file: only its beginning is there.
   */
  public function halfWritten(string $path): void {
    $this->write($path, "name: 'Tok");
  }

  /**
   * Writes a file, over the one before.
   */
  private function write(string $path, string $content): void {
    $file = $this->root . '/' . $path;
    if (!is_dir(dirname($file))) {
      mkdir(dirname($file), 0777, TRUE);
    }
    file_put_contents($file, $content);
  }

}
