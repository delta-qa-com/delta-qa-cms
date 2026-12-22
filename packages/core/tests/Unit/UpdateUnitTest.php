<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Tests\Unit;

use DeltaQa\Cms\Core\Model\Update;
use DeltaQa\Cms\Core\Model\UpdateItem;
use DeltaQa\Cms\Core\Model\UpdateKind;
use PHPUnit\Framework\TestCase;

/**
 * An update as one call says it: twenty pieces of software at most, each with its two versions.
 */
final class UpdateUnitTest extends TestCase {

  public function testAnUpdateNamesOneToTwentyPiecesOfSoftware(): void {
    self::assertCount(Update::MAX_ITEMS, (new Update(UpdateKind::Extension, FALSE, self::items(Update::MAX_ITEMS)))->items);
  }

  public function testAnUpdateWithoutAnItemIsRefused(): void {
    $this->expectException(\InvalidArgumentException::class);

    new Update(UpdateKind::Extension, FALSE, []);
  }

  public function testAnUpdateOfMoreThanTwentyItemsIsRefused(): void {
    $this->expectException(\InvalidArgumentException::class);

    new Update(UpdateKind::Extension, FALSE, self::items(Update::MAX_ITEMS + 1));
  }

  public function testAnItemWithoutOneOfItsVersionsIsRefused(): void {
    $this->expectException(\InvalidArgumentException::class);

    new UpdateItem('WooCommerce', '9.4', ' ');
  }

  public function testANameAndAVersionLongerThanDeltaQaKeepsAreSentCut(): void {
    $item = (new UpdateItem(str_repeat('n', 101), str_repeat('1', 40), str_repeat('2', 41)))->toJson();

    self::assertSame(str_repeat('n', 99) . '…', $item['name']);
    self::assertSame(str_repeat('1', 40), $item['from']);
    self::assertSame(str_repeat('2', 39) . '…', $item['to']);
  }

  /**
   * @return list<UpdateItem>
   */
  private static function items(int $count): array {
    return array_map(static fn (int $i): UpdateItem => new UpdateItem('plugin-' . $i, '1.0', '1.1'), range(0, $count - 1));
  }

}
