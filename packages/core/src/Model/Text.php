<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Model;

/**
 * A text of the CMS, brought to what the contract accepts.
 *
 * It is a title, the name of a plugin, a version. A longer one is cut, and ends
 * with "…": a site whose title is long is linked, and its updates said, all the
 * same.
 *
 * @internal
 */
final class Text {

  private const CUT = '…';

  /**
   * Cuts a text that is too long.
   *
   * @param string $text
   *   The text.
   * @param int $max
   *   The most characters the contract accepts. A character outside the basic
   *   plane, as an emoji, counts for two.
   *
   * @return string
   *   The text, within the limit.
   */
  public static function atMost(string $text, int $max): string {
    $characters = self::characters($text);
    if (array_sum(array_map(self::units(...), $characters)) <= $max) {
      return implode('', $characters);
    }
    $kept = '';
    $left = $max - self::units(self::CUT);
    foreach ($characters as $character) {
      $left -= self::units($character);
      if ($left < 0) {
        break;
      }
      $kept .= $character;
    }

    return rtrim($kept) . self::CUT;
  }

  /**
   * Splits a text into its characters.
   *
   * @param string $text
   *   The text.
   *
   * @return list<string>
   *   The characters, the bytes that are not UTF-8 as U+FFFD.
   */
  private static function characters(string $text): array {
    $readable = json_decode(json_encode($text, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE), FALSE, 1, JSON_THROW_ON_ERROR);
    $characters = is_string($readable) ? preg_split('//u', $readable, -1, PREG_SPLIT_NO_EMPTY) : FALSE;
    if ($characters === FALSE) {
      throw new \LogicException('A text made readable could not be cut into its characters');
    }

    return $characters;
  }

  /**
   * Returns how many characters of the contract a character counts for.
   */
  private static function units(string $character): int {
    return strlen($character) === 4 ? 2 : 1;
  }

}
