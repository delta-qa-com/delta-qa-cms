<?php

declare(strict_types=1);

namespace Drupal\Tests\delta_qa\Unit;

use Drupal\Component\Gettext\PoItem;
use Drupal\Component\Gettext\PoStreamReader;
use Drupal\Component\Serialization\Yaml;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * The French translation says every text of the module, and nothing more.
 *
 * @group delta_qa
 */
#[Group('delta_qa')]
final class TranslationsTest extends UnitTestCase {

  /**
   * The functions whose first literal arguments are texts to translate.
   */
  private const CALLS = ['t' => 1, 'TranslatableMarkup' => 1, 'formatPlural' => 2];

  /**
   * Every text of the module has its French, and no French is left over.
   */
  public function testFrenchTranslatesEveryTextOfTheModule(): void {
    $translated = self::french();

    $texts = self::texts();
    $missing = array_values(array_diff($texts, array_keys($translated)));
    $stale = array_values(array_diff(array_keys($translated), $texts));

    self::assertSame([], $missing, 'Texts of the module without a French translation');
    self::assertSame([], $stale, 'French translations of texts the module no longer has');
    foreach ($translated as $source => $translation) {
      self::assertNotSame('', $translation, "The French translation of « $source » is empty");
    }
  }

  /**
   * The French of a text keeps its placeholders.
   */
  public function testFrenchKeepsThePlaceholders(): void {
    foreach (self::french() as $source => $translation) {
      preg_match_all('/[@:%]\w+/', $source, $expected);
      preg_match_all('/[@:%]\w+/', $translation, $found);
      $expected = array_unique($expected[0]);
      $found = array_unique($found[0]);
      sort($expected);
      sort($found);
      self::assertSame($expected, $found, "The placeholders of « $source »");
    }
  }

  /**
   * The French translations, by source text; a plural joined by a NUL byte.
   *
   * @return array<string, string>
   *   Each translation.
   */
  private static function french(): array {
    $reader = new PoStreamReader();
    $reader->setURI(self::module() . '/translations/delta_qa.fr.po');
    $reader->open();
    $translations = [];
    // readItem() answers NULL past the last item; its documentation omits it.
    /** @var \Drupal\Component\Gettext\PoItem|null $item */
    $item = $reader->readItem();
    while ($item !== NULL) {
      $translations[self::joined($item->getSource())] = self::joined($item->getTranslation());
      $item = $reader->readItem();
    }
    $reader->close();
    ksort($translations);
    return $translations;
  }

  /**
   * A text of a translation file, its plural forms joined by a NUL byte.
   */
  private static function joined(mixed $text): string {
    $forms = is_array($text) ? $text : [$text];
    foreach ($forms as $form) {
      self::assertIsString($form);
    }
    /** @var list<string> $forms */
    return implode(PoItem::DELIMITER, $forms);
  }

  /**
   * The texts the module translates: in its code and in its YAML files.
   *
   * @return list<string>
   *   Each text, a plural joined by a NUL byte.
   */
  private static function texts(): array {
    $module = self::module();
    $texts = [];
    $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator("$module/src", \FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
      if ($file instanceof \SplFileInfo && $file->getExtension() === 'php') {
        array_push($texts, ...self::textsOfCode((string) file_get_contents($file->getPathname())));
      }
    }
    array_push($texts, ...self::textsOfCode((string) file_get_contents("$module/delta_qa.module")));

    $info = self::yaml("$module/delta_qa.info.yml");
    $texts[] = self::joined($info['name'] ?? NULL);
    $texts[] = self::joined($info['description'] ?? NULL);
    foreach (self::yaml("$module/delta_qa.links.menu.yml") as $link) {
      self::assertIsArray($link);
      $texts[] = self::joined($link['title'] ?? NULL);
      $texts[] = self::joined($link['description'] ?? NULL);
    }
    foreach (self::yaml("$module/delta_qa.routing.yml") as $route) {
      self::assertIsArray($route);
      $defaults = $route['defaults'] ?? [];
      self::assertIsArray($defaults);
      if (isset($defaults['_title'])) {
        $texts[] = self::joined($defaults['_title']);
      }
    }
    $texts = array_values(array_unique($texts));
    sort($texts);
    return $texts;
  }

  /**
   * A YAML file of the module.
   *
   * @return array<mixed>
   *   What it holds.
   */
  private static function yaml(string $file): array {
    $content = Yaml::decode((string) file_get_contents($file));
    self::assertIsArray($content, "$file holds no mapping");
    return $content;
  }

  /**
   * The literal texts given to the translation functions of a PHP file.
   *
   * @return list<string>
   *   Each text, a plural joined by a NUL byte.
   */
  private static function textsOfCode(string $code): array {
    $tokens = array_values(array_filter(
      token_get_all($code),
      static fn($token) => !is_array($token) || !in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], TRUE),
    ));
    $texts = [];
    foreach ($tokens as $at => $token) {
      if (!is_array($token) || $token[0] !== T_STRING || !isset(self::CALLS[$token[1]]) || ($tokens[$at + 1] ?? NULL) !== '(') {
        continue;
      }
      $next = $at + 2;
      if ($token[1] === 'formatPlural') {
        // The count comes first: skip to the first comma.
        while (($tokens[$next] ?? ',') !== ',') {
          $next++;
        }
        $next++;
      }
      $literals = [];
      while (count($literals) < self::CALLS[$token[1]] && is_array($tokens[$next] ?? NULL) && $tokens[$next][0] === T_CONSTANT_ENCAPSED_STRING) {
        $literals[] = stripcslashes(substr($tokens[$next][1], 1, -1));
        $next += 2;
      }
      self::assertCount(self::CALLS[$token[1]], $literals, "A call to {$token[1]}() at line {$token[2]} translates no literal text");
      $texts[] = implode(PoItem::DELIMITER, $literals);
    }
    return $texts;
  }

  /**
   * The directory of the module.
   */
  private static function module(): string {
    return dirname(__DIR__, 3);
  }

}
