<?php

declare(strict_types=1);

namespace Drupal\delta_qa;

use Drupal\Core\Site\Settings;
use Drupal\delta_qa\Exception\UnreadableSecretException;

/**
 * Seals what the module keeps in the database, with a key drawn from hash_salt.
 *
 * The tokens of the connection and the PKCE verifier of a connection under way
 * are sealed: a copy of the database alone does not give them. When the
 * hash_salt of settings.php changes, what was sealed cannot be opened: open()
 * raises, and the person connects the site again.
 */
final class SecretBox {

  private const CONTEXT = 'delta-qa-connection';

  /**
   * Whether this PHP can seal anything: some hosts turn its sodium off.
   */
  public static function isUsable(): bool {
    return function_exists('sodium_crypto_secretbox');
  }

  /**
   * Seals a secret.
   *
   * @param array<string, scalar> $secret
   *   The secret.
   *
   * @return string
   *   The secret sealed, in base64: nonce, then cipher.
   */
  public function seal(#[\SensitiveParameter] array $secret): string {
    $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
    $plain = json_encode($secret, JSON_THROW_ON_ERROR);
    return base64_encode($nonce . sodium_crypto_secretbox($plain, $nonce, self::key()));
  }

  /**
   * Opens a secret sealed by seal().
   *
   * @param mixed $sealed
   *   What the database gave back.
   *
   * @return array<array-key, mixed>
   *   What seal() was given.
   *
   * @throws \Drupal\delta_qa\Exception\UnreadableSecretException
   *   When the secret was sealed with another hash_salt, or is not sealed.
   */
  public function open(#[\SensitiveParameter] mixed $sealed): array {
    $bytes = is_string($sealed) ? base64_decode($sealed, TRUE) : FALSE;
    if ($bytes === FALSE || strlen($bytes) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
      throw new UnreadableSecretException('The stored value is not a value this module sealed');
    }
    $plain = sodium_crypto_secretbox_open(
      substr($bytes, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
      substr($bytes, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
      self::key(),
    );
    if ($plain === FALSE) {
      throw new UnreadableSecretException('The stored value was sealed with another hash_salt of settings.php');
    }
    $secret = json_decode($plain, TRUE, 4, JSON_THROW_ON_ERROR);
    return is_array($secret) ? $secret : throw new UnreadableSecretException('The stored value holds no secret of this module');
  }

  /**
   * The key, drawn from the hash_salt of settings.php.
   */
  private static function key(): string {
    return sodium_crypto_generichash(Settings::getHashSalt() . self::CONTEXT, '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
  }

}
