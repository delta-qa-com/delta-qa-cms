<?php

declare(strict_types=1);

namespace Drupal\Tests\delta_qa\Kernel;

use Drupal\Tests\HttpKernelUiHelperTrait;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The page of the module, read by a person signed in, as its script reads it.
 *
 * @group delta_qa
 */
#[Group('delta_qa')]
#[RunTestsInSeparateProcesses]
final class SettingsPageTest extends DeltaQaKernelTestBase {

  use HttpKernelUiHelperTrait;
  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->setCurrentUser($this->createUser(['administer site configuration']));
    $this->linked();
  }

  /**
   * The state, then the photo: each at the address the page gives.
   */
  public function testTheScriptReadsTheStateAndThePhotoAtTheAddressesOfThePage(): void {
    // After the page, the admin reads the state of the site once.
    $this->delta()->answer(200, self::site(0));
    $this->drupalGet('admin/config/services/delta-qa');
    $this->assertSession()->statusCodeEquals(200);
    $status = $this->addressOfThePage('data-delta-qa-status');
    $photo = $this->addressOfThePage('data-delta-qa-photo');

    $this->delta()->answer(200, self::site(0));
    $this->drupalGet($status, [], ['Accept' => 'application/json']);
    $this->assertSession()->statusCodeEquals(200);
    $answer = json_decode($this->getSession()->getPage()->getContent(), TRUE, 8, JSON_THROW_ON_ERROR);
    self::assertIsArray($answer);
    self::assertSame('verified', $answer['state']);
    self::assertTrue($answer['photo']);

    $this->delta()->answer(200, 'the bytes of the photo', ['Content-Type' => 'image/jpeg']);
    $this->drupalGet($photo);
    $this->assertSession()->statusCodeEquals(200);
    self::assertSame('the bytes of the photo', $this->getSession()->getPage()->getContent());
  }

  /**
   * An address the page gives its script, in an attribute of its HTML.
   */
  private function addressOfThePage(string $attribute): string {
    $element = $this->getSession()->getPage()->find('css', '[' . $attribute . ']');
    self::assertNotNull($element, 'The page gives no ' . $attribute . '.');
    $address = $element->getAttribute($attribute);
    self::assertIsString($address);
    self::assertStringContainsString('token=', $address);
    return $address;
  }

}
