<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress\Tests\Unit;

use DeltaQa\WordPress\OptionConnectionStore;
use DeltaQa\WordPress\OffsetTimezones;
use DeltaQa\WordPress\ReturnAddressPolicy;
use DeltaQa\WordPress\SecretBox;
use DeltaQa\WordPress\Tests\Support\WordPressTestCase;
use DeltaQa\WordPress\UnnamedTimezoneException;
use DeltaQa\WordPress\UnreadableSecretException;
use DeltaQa\WordPress\WordPressSite;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\OAuth\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * The sealed values, the return address, and what the site declares.
 */
final class SecretsAndSiteUnitTest extends WordPressTestCase
{
    #[Test]
    #[TestDox('a sealed value opens with the same secret keys, never with others')]
    public function sealed(): void
    {
        $sealed = SecretBox::seal('dqo_secret');

        self::assertStringNotContainsString('dqo_secret', $sealed);
        self::assertSame('dqo_secret', SecretBox::open($sealed));
        $this->salt = 'other-keys';
        $this->expectException(UnreadableSecretException::class);
        SecretBox::open($sealed);
    }

    #[Test]
    #[TestDox('no connection stored is « not connected »; one sealed with other keys is a failure, never « not connected »')]
    public function store(): void
    {
        $store = new OptionConnectionStore();
        self::assertNull($store->load());

        $store->save(new Connection('client-1', 'dqo_a', 'dqr_r', new \DateTimeImmutable('@2000000000')));
        $this->salt = 'other-keys';

        $this->expectException(UnreadableSecretException::class);
        $store->load();
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function returnAddresses(): iterable
    {
        yield 'https' => ['https://shop.example/wp-admin/admin.php?page=delta-qa', true];
        yield 'http on this computer' => ['http://localhost:8080/wp-admin/admin.php?page=delta-qa', true];
        yield 'http on 127.0.0.1' => ['http://127.0.0.1/wp-admin/admin.php?page=delta-qa', true];
        yield 'plain http' => ['http://shop.example/wp-admin/admin.php?page=delta-qa', false];
        yield 'not an address' => ['/wp-admin/admin.php', false];
    }

    #[Test]
    #[DataProvider('returnAddresses')]
    #[TestDox('the return address $address is accepted: $accepted')]
    public function returnAddress(string $address, bool $accepted): void
    {
        self::assertSame($accepted, ReturnAddressPolicy::accepts($address));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function timezones(): iterable
    {
        yield 'a city' => ['Europe/Paris', 'Europe/Paris'];
        yield 'UTC' => ['UTC', 'UTC'];
        yield 'no offset' => ['+00:00', 'UTC'];
        yield 'two hours east' => ['+02:00', 'Etc/GMT-2'];
        yield 'five hours west' => ['-05:00', 'Etc/GMT+5'];
        yield 'India' => ['+05:30', 'Asia/Kolkata'];
        yield 'Nepal' => ['+05:45', 'Asia/Kathmandu'];
        yield 'the Marquesas' => ['-09:30', 'Pacific/Marquesas'];
    }

    #[Test]
    #[DataProvider('timezones')]
    #[TestDox('the time zone $wordpress is declared $declared')]
    public function timezone(string $wordpress, string $declared): void
    {
        $this->timezone = $wordpress;

        self::assertSame($declared, WordPressSite::timezone());
    }

    /**
     * The offsets Settings > General offers, in hours, as WordPress lists them (`wp_timezone_choice()`).
     */
    private const WORDPRESS_OFFSETS = [
        -12, -11.5, -11, -10.5, -10, -9.5, -9, -8.5, -8, -7.5, -7, -6.5, -6, -5.5, -5, -4.5, -4, -3.5, -3, -2.5, -2,
        -1.5, -1, -0.5, 0, 0.5, 1, 1.5, 2, 2.5, 3, 3.5, 4, 4.5, 5, 5.5, 5.75, 6, 6.5, 7, 7.5, 8, 8.5, 8.75, 9, 9.5, 10,
        10.5, 11, 11.5, 12, 12.75, 13, 13.75, 14,
    ];

    /**
     * @return string an offset in hours, as `wp_timezone_string()` writes it
     */
    private static function written(float|int $hours): string
    {
        $whole = (int) $hours;

        return sprintf('%s%02d:%02d', $hours < 0 ? '-' : '+', abs($whole), abs(($hours - $whole) * 60));
    }

    /**
     * @return bool whether the zone keeps the offset all year, ten years ahead
     */
    private static function keeps(string $zone, int $seconds): bool
    {
        $from = (new \DateTimeImmutable('2026-01-01T00:00:00Z'))->getTimestamp();
        $transitions = (new \DateTimeZone($zone))->getTransitions($from, $from + 10 * 366 * 86400);
        foreach ($transitions as $transition) {
            if ($transition['offset'] !== $seconds) {
                return false;
            }
        }

        return true;
    }

    #[Test]
    #[TestDox('the table names every offset WordPress offers, no other: each by a zone that keeps it all year; null only where no zone of the IANA database does')]
    public function everyOffsetOfWordPress(): void
    {
        self::assertSame(array_map(self::written(...), self::WORDPRESS_OFFSETS), array_keys(OffsetTimezones::BY_OFFSET));
        // The zones of the database, and the fixed zones of whole hours, Etc/GMT-14 to Etc/GMT+12.
        $zones = [...\DateTimeZone::listIdentifiers(), ...array_map(static fn (int $hours): string => sprintf('Etc/GMT%+d', $hours), range(-14, 12))];
        foreach (self::WORDPRESS_OFFSETS as $hours) {
            $seconds = (int) round($hours * 3600);
            $zone = OffsetTimezones::BY_OFFSET[self::written($hours)];
            if ($zone !== null) {
                self::assertTrue(self::keeps($zone, $seconds), $zone . ' keeps ' . self::written($hours));
                continue;
            }
            foreach ($zones as $candidate) {
                self::assertFalse(self::keeps($candidate, $seconds), $candidate . ' keeps ' . self::written($hours) . ': name it');
            }
        }
    }

    #[Test]
    #[TestDox('an offset no zone keeps all year is refused by name, as one WordPress does not offer: never a zone of another offset')]
    public function offsetsWithoutZone(): void
    {
        foreach (['+10:30', '-03:30', '+12:45', '+05:20'] as $offset) {
            $this->timezone = $offset;
            try {
                WordPressSite::timezone();
                self::fail($offset . ' is refused');
            } catch (UnnamedTimezoneException $refused) {
                self::assertStringContainsString($offset, $refused->getMessage());
            }
        }
    }
}
