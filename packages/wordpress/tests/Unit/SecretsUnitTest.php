<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress\Tests\Unit;

use DeltaQa\WordPress\OptionConnectionStore;
use DeltaQa\WordPress\SecretBox;
use DeltaQa\WordPress\Tests\Support\WordPressTestCase;
use DeltaQa\WordPress\UnreadableSecretException;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Exception\ConnectionLostException;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Link\Unlinked;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\OAuth\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * What the plugin seals in the database, and what it says when it no longer opens.
 */
final class SecretsUnitTest extends WordPressTestCase
{
    #[Test]
    #[TestDox('a sealed value says nothing of itself, never twice the same, and opens with the same secret keys')]
    public function sealed(): void
    {
        $sealed = SecretBox::seal(['token' => 'dqo_secret', 'expiresAt' => 12]);

        self::assertStringNotContainsString('dqo_secret', (string) base64_decode($sealed, true));
        self::assertNotSame($sealed, SecretBox::seal(['token' => 'dqo_secret', 'expiresAt' => 12]));
        self::assertSame(['token' => 'dqo_secret', 'expiresAt' => 12], SecretBox::open($sealed));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function unreadable(): iterable
    {
        yield 'nothing' => [false];
        yield 'not base64' => ['a value someone wrote'];
        yield 'too short' => [base64_encode('short')];
        yield 'changed' => [base64_encode(str_repeat('x', 60))];
    }

    #[Test]
    #[DataProvider('unreadable')]
    #[TestDox('a value this plugin did not seal is refused')]
    public function refused(mixed $value): void
    {
        $this->expectException(UnreadableSecretException::class);

        SecretBox::open($value);
    }

    #[Test]
    #[TestDox('no connection kept is « none »; one sealed with other secret keys, or by another version, is lost, and says why')]
    public function connection(): void
    {
        $store = new OptionConnectionStore();
        self::assertNull($store->load());
        $store->save(new Connection('client-1', 'dqo_a', 'dqr_r', new \DateTimeImmutable('@2000000000')));
        self::assertSame('dqr_r', $store->reload()?->refreshToken);

        $this->salt = 'other-keys';
        self::assertSame(Unlinked::KeysChanged, self::lost($store)->reason);

        update_option('delta_qa_connection', SecretBox::seal(['token' => 'of-another-version']), false);
        self::assertSame(Unlinked::KeysChanged, self::lost($store)->reason);

        $store->forget();
        self::assertNull($store->load());
    }

    #[Test]
    #[TestDox('the connection of now is read, written and forgotten, whatever this request has read before another one changed it')]
    public function meanwhileAnotherRequest(): void
    {
        $store = new OptionConnectionStore();
        $connection = new Connection('client-1', 'dqo_a', 'dqr_r', new \DateTimeImmutable('@2000000000'));
        self::assertNull($store->load());
        $this->meanwhile(static fn () => $store->save($connection));
        self::assertNull($store->load(), 'WordPress reads an option once by request');
        self::assertSame('dqr_r', $store->reload()?->refreshToken);

        $this->meanwhile($store->forget(...));
        $store->save($connection);
        $this->forgetTheRequest();
        self::assertSame('dqr_r', $store->load()?->refreshToken);

        $this->meanwhile($store->forget(...));
        $store->forget();
        self::assertNull($store->load());
    }

    private static function lost(OptionConnectionStore $store): ConnectionLostException
    {
        try {
            $store->load();
        } catch (ConnectionLostException $lost) {
            return $lost;
        }
        self::fail('The connection was read');
    }
}
