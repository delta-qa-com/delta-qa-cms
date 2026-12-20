<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Tests\Unit;

use DeltaQa\Cms\Core\Model\Update;
use DeltaQa\Cms\Core\Model\UpdateItem;
use DeltaQa\Cms\Core\Model\UpdateKind;
use PHPUnit\Framework\TestCase;

/**
 * An update as one call says it: twenty pieces of software at most, a larger update said in parts.
 */
final class UpdateUnitTest extends TestCase
{
    public function testAnUpdateNamesOneToTwentyPiecesOfSoftware(): void
    {
        self::assertCount(Update::MAX_ITEMS, (new Update(UpdateKind::Extension, false, self::items(Update::MAX_ITEMS)))->items);
    }

    public function testAnUpdateWithoutAnItemIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new Update(UpdateKind::Extension, false, []);
    }

    public function testAnUpdateOfMoreThanTwentyItemsIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new Update(UpdateKind::Extension, false, self::items(Update::MAX_ITEMS + 1));
    }

    public function testALargeUpdateIsSaidInPartsOfTwentyInItsOrder(): void
    {
        $parts = Update::inParts(UpdateKind::Extension, true, self::items(45));

        self::assertSame([20, 20, 5], array_map(static fn (Update $part): int => count($part->items), $parts));
        self::assertSame('plugin-20', $parts[1]->items[0]->name);
        foreach ($parts as $part) {
            self::assertSame(UpdateKind::Extension, $part->kind);
            self::assertTrue($part->automatic);
        }
    }

    public function testNothingMovedIsNoUpdate(): void
    {
        self::assertSame([], Update::inParts(UpdateKind::Theme, false, []));
    }

    public function testAnUpdateKeptAsItsJsonIsReadBackTheSame(): void
    {
        $update = new Update(UpdateKind::Core, true, [new UpdateItem('WordPress', '6.8', '6.9')]);

        self::assertEquals($update, Update::fromJson($update->toJson()));
    }

    public function testAKeptUpdateThatIsNotOneIsRefused(): void
    {
        $this->expectException(\UnexpectedValueException::class);

        Update::fromJson(['kind' => 'PLUGIN', 'automatic' => true, 'items' => [['name' => 'x', 'from' => '1', 'to' => '2']]]);
    }

    /**
     * @return list<UpdateItem>
     */
    private static function items(int $count): array
    {
        return array_map(static fn (int $i): UpdateItem => new UpdateItem('plugin-' . $i, '1.0', '1.1'), range(0, $count - 1));
    }
}
