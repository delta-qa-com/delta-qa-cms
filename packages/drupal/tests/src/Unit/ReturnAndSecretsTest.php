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
      'https' => ['https://gooddeal.example/admin/config/services/delta-qa/return', TRUE],
      'http on this computer' => ['http://localhost/admin/config/services/delta-qa/return', TRUE],
      'http on the loopback' => ['http://127.0.0.1:8080/admin', TRUE],
      'http on IPv6 loopback' => ['http://[::1]/admin', TRUE],
      'plain http' => ['http://gooddeal.example/admin/config/services/delta-qa/return', FALSE],
      'no host' => ['https:///admin', FALSE],
      'another scheme' => ['ftp://gooddeal.example/', FALSE],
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
   * A secret sealed opens with the same hash_salt, never with another.
   */
  public function testSealedSecretOpensOnlyWithItsSalt(): void {
    new Settings(['hash_salt' => 'the-salt-of-this-site']);
    $box = new SecretBox();
    $secret = ['refresh' => 'refresh-of-the-test', 'until' => 900];
    $sealed = $box->seal($secret);

    self::assertStringNotContainsString('refresh', $sealed . base64_decode($sealed, TRUE));
    self::assertNotSame($sealed, $box->seal($secret), 'Two seals of one secret tell nothing of it');
    self::assertSame($secret, $box->open($sealed));

    new Settings(['hash_salt' => 'another-salt']);
    $this->expectException(UnreadableSecretException::class);
    $box->open($sealed);
  }

  /**
   * What this module did not seal.
   *
   * @return array<string, array{mixed}>
   *   What the database may give back.
   */
  public static function notSealed(): array {
    return [
      'nothing' => [NULL],
      'a list' => [['a']],
      'no base64' => ['*'],
      'too short' => [base64_encode('short')],
      'other bytes' => [base64_encode(str_repeat('x', 60))],
    ];
  }

  /**
   * A damaged value is refused, never taken for a secret.
   *
   * @dataProvider notSealed
   */
  #[DataProvider('notSealed')]
  public function testRefusesWhatItDidNotSeal(mixed $kept): void {
    new Settings(['hash_salt' => 'the-salt-of-this-site']);

    $this->expectException(UnreadableSecretException::class);

    (new SecretBox())->open($kept);
  }

}
