<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Tests\Unit;

use DeltaQa\Cms\Core\Link\SiteAddress;
use PHPUnit\Framework\TestCase;

final class SiteAddressUnitTest extends TestCase {

  public function testTheAddressIsNotReadableInItsFingerprint(): void {
    // The tools that copy a site rewrite its address wherever they read it.
    self::assertStringNotContainsString('gooddeal', (string) SiteAddress::fingerprint('https://gooddeal.example'));
  }

  public function testAnAddressWithoutHostTellsNothing(): void {
    self::assertNull(SiteAddress::fingerprint(''));
    self::assertNull(SiteAddress::fingerprint('/shop'));
    self::assertNull(SiteAddress::fingerprint('http:///shop'));
  }

  public function testAHostThatOnlyLooksLikeWwwIsAnotherSite(): void {
    self::assertNotSame(SiteAddress::fingerprint('https://www2.gooddeal.example'), SiteAddress::fingerprint('https://gooddeal.example'));
  }

}
