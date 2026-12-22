<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Tests\Unit;

use DeltaQa\Cms\Core\Model\Text;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TextUnitTest extends TestCase {

  #[DataProvider('texts')]
  public function testATextLongerThanDeltaQaKeepsIsCut(string $text, int $max, string $expected): void {
    self::assertSame($expected, Text::atMost($text, $max));
  }

  /**
   * @return iterable<string, array{string, int, string}>
   */
  public static function texts(): iterable {
    yield 'short' => ['GoodDeal', 10, 'GoodDeal'];
    yield 'just as long' => ['GoodDeal', 8, 'GoodDeal'];
    yield 'one too many' => ['GoodDeals', 8, 'GoodDea…'];
    yield 'accents count for one' => ['éééé', 4, 'éééé'];
    yield 'an emoji counts for two' => ['🛒🛒', 3, '🛒…'];
    yield 'an emoji is never cut in two' => ['a🛒b', 3, 'a…'];
    yield 'no space before the cut' => ['Good Deal', 6, 'Good…'];
    yield 'bytes that are no text are shown so' => ["Good\xFFDeal", 20, "Good\u{FFFD}Deal"];
    yield 'nothing' => ['', 5, ''];
  }

}
