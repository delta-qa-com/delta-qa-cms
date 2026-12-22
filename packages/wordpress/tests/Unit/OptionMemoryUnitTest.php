<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress\Tests\Unit;

use DeltaQa\WordPress\OptionConnectionStore;
use DeltaQa\WordPress\OptionMemory;
use DeltaQa\WordPress\Tests\Support\WordPressTestCase;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Link\Kept;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\OAuth\Connection;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * What the plugin keeps in the options of the site, where another request, or another tool, may write too.
 */
final class OptionMemoryUnitTest extends WordPressTestCase
{
    #[Test]
    #[TestDox('what another request wrote since is read once it is asked again: loaded with every page, on its own, or absent before')]
    public function readAgain(): void
    {
        $memory = new OptionMemory();
        $memory->write(Kept::Site, ['id' => 'site-1']);
        $memory->write(Kept::Launch, ['at' => 1]);
        $this->forgetTheRequest();
        $read = static fn (): array => [$memory->read(Kept::Site), $memory->read(Kept::Launch), $memory->read(Kept::Unlinked)];
        $before = [['id' => 'site-1'], ['at' => 1], null];
        self::assertSame($before, $read());
        $this->meanwhile(static function () use ($memory): void {
            $memory->write(Kept::Site, ['id' => 'site-2']);
            $memory->write(Kept::Launch, ['at' => 2]);
            $memory->write(Kept::Unlinked, ['reason' => 'removed']);
        });
        self::assertSame($before, $read(), 'WordPress reads an option once by request');

        $memory->refresh();

        self::assertSame([['id' => 'site-2'], ['at' => 2], ['reason' => 'removed']], $read());
    }

    #[Test]
    #[TestDox('what is kept is written, and what is forgotten is gone, though another request has deleted it since this one read it')]
    public function writtenWhateverHappenedMeanwhile(): void
    {
        $memory = new OptionMemory();
        $kept = [Kept::Site, Kept::Launch];
        $written = static function () use ($memory, $kept): void {
            array_map(static fn (Kept $what) => $memory->write($what, ['at' => 1]), $kept);
        };
        $deleted = static function () use ($memory, $kept): void {
            array_map($memory->forget(...), $kept);
        };
        $read = static fn (): array => array_map($memory->read(...), $kept);
        $written();
        self::assertSame([['at' => 1], ['at' => 1]], $read());

        $this->meanwhile($deleted);
        $deleted();
        self::assertSame([null, null], $read());

        $written();
        $this->meanwhile($deleted);
        $written();
        self::assertSame([['at' => 1], ['at' => 1]], $read());
        $this->forgetTheRequest();
        self::assertSame([['at' => 1], ['at' => 1]], $read());
    }

    #[Test]
    #[TestDox('the connection is read again with the site: this request never holds the site of one link and the connection of another')]
    public function readAgainWithTheConnection(): void
    {
        $memory = new OptionMemory();
        $connections = new OptionConnectionStore();
        $linked = static function (string $site) use ($memory, $connections): void {
            $connections->save(new Connection('client of ' . $site, 'dqo_a', 'dqr_r', new \DateTimeImmutable('@2000000000')));
            $memory->write(Kept::Site, ['id' => $site]);
        };
        $held = static fn (): array => [$memory->read(Kept::Site), $connections->load()?->clientId];
        $linked('site-1');
        self::assertSame([['id' => 'site-1'], 'client of site-1'], $held());
        $this->meanwhile(static fn () => $linked('site-2'));

        $memory->write(Kept::Declared, ['name' => 'GoodDeal']);

        self::assertSame([['id' => 'site-2'], 'client of site-2'], $held());
    }

    #[Test]
    #[TestDox('an option a copy tool has broken, that WordPress reads as false, is as good as none')]
    public function broken(): void
    {
        $this->options['delta_qa_site'] = false;

        self::assertNull((new OptionMemory())->read(Kept::Site));
    }
}
