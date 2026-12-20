<?php

declare(strict_types=1);

namespace Drupal\Tests\delta_qa\Unit;

use Drupal\Core\Site\Settings;
use Drupal\delta_qa\Exception\UnreadableSecretException;
use Drupal\delta_qa\ReturnAddressPolicy;
use Drupal\delta_qa\SecretBox;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * The return address of the window, and the secrets kept sealed.
 *
 * @group delta_qa
 */
#[Group('delta_qa')]
final class ReturnAndSecretsTest extends UnitTestCase {

  /**
   * The addresses Delta-QA sends the browser back to, or not.
   *
   * @return array<string, array{string, bool}>
   *   Each address, and whether it is accepted.
   */
  public static function addresses(): array {
    return [
      'https' => ['https://shop.example/admin/config/services/delta-qa/return', TRUE],
      'http on this computer' => ['http://localhost/admin/config/services/delta-qa/return', TRUE],
      'http on the loopback' => ['http://127.0.0.1:8080/admin', TRUE],
      'http on IPv6 loopback' => ['http://[::1]/admin', TRUE],
      'plain http' => ['http://shop.example/admin/config/services/delta-qa/return', FALSE],
      'no host' => ['https:///admin', FALSE],
      'another scheme' => ['ftp://shop.example/', FALSE],
    ];
  }

  /**
   * Https, or http on this very computer.
   *
   * @dataProvider addresses
   */
  #[DataProvider('addresses')]
  public function testAcceptsHttpsOrThisComputer(string $address, bool $accepted): void {
    self::assertSame($accepted, ReturnAddressPolicy::accepts($address));
  }

  /**
   * A value sealed opens with the same hash_salt, never with another.
   */
  public function testSealedValueOpensOnlyWithItsSalt(): void {
    new Settings(['hash_salt' => 'the-salt-of-this-site']);
    $box = new SecretBox();
    $sealed = $box->seal('dqr_refresh-of-the-test');

    self::assertStringNotContainsString('dqr_refresh', base64_decode($sealed, TRUE) ?: '');
    self::assertSame('dqr_refresh-of-the-test', $box->open($sealed));

    new Settings(['hash_salt' => 'another-salt']);
    $this->expectException(UnreadableSecretException::class);
    $box->open($sealed);
  }

}
