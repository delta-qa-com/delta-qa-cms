<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress;

/**
 * Seals what the plugin keeps in the database — the tokens of the connection, the PKCE verifier of an
 * authorization under way — with a key drawn from the secret keys of `wp-config.php` (`wp_salt`). A copy of the
 * database alone does not give the tokens.
 *
 * When the keys of `wp-config.php` change, what was sealed cannot be opened: {@see open()} raises, and the person
 * connects the site again.
 */
final class SecretBox
{
    private const CONTEXT = 'delta-qa-connection';

    /**
     * @return string the value sealed, in base64: nonce, then cipher
     */
    public static function seal(#[\SensitiveParameter] string $plain): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- the cipher, stored as text in an option.
        return base64_encode($nonce . sodium_crypto_secretbox($plain, $nonce, self::key()));
    }

    /**
     * @throws UnreadableSecretException when the value was sealed with other keys, or is not a sealed value
     */
    public static function open(#[\SensitiveParameter] string $sealed): string
    {
        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- the cipher, stored as text in an option.
        $bytes = base64_decode($sealed, true);
        if ($bytes === false || strlen($bytes) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            throw new UnreadableSecretException('The stored value is not a value this plugin sealed');
        }
        $plain = sodium_crypto_secretbox_open(
            substr($bytes, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            substr($bytes, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            self::key(),
        );
        if ($plain === false) {
            throw new UnreadableSecretException('The stored value was sealed with other secret keys of wp-config.php');
        }

        return $plain;
    }

    private static function key(): string
    {
        return sodium_crypto_generichash(wp_salt('auth') . self::CONTEXT, '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
    }
}
