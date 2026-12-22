<?php

declare(strict_types=1);

namespace Drupal\Tests\delta_qa\Unit;

use Drupal\delta_qa\CmsCore\Exception\OAuthErrorException;
use Drupal\delta_qa\CmsCore\Failure\Failure;
use Drupal\delta_qa\CmsCore\Failure\FailureKind;
use Drupal\delta_qa\Messages;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * The sentences no gesture of the other tests leads to.
 *
 * @group delta_qa
 */
#[Group('delta_qa')]
final class MessagesTest extends UnitTestCase {

  /**
   * The sentences, in English.
   */
  private function messages(): Messages {
    $messages = new Messages();
    $messages->setStringTranslation($this->getStringTranslationStub());
    return $messages;
  }

  /**
   * Why a check could not finish.
   *
   * @return array<string, array{string, string}>
   *   What Delta-QA calls it, and what the admin says.
   */
  public static function reasons(): array {
    return [
      'too long' => ['SCAN_NAVIGATION_TIMEOUT', 'A page of your site took too long to respond.'],
      'unreachable' => [
        'SCAN_NETWORK_ERROR',
        'Your site was unreachable: network, DNS, certificate, or a redirect that never ends.',
      ],
      'an error of the site' => [
        'SCAN_SITE_ANSWERED_ERROR',
        'Your site answered with an error instead of showing a page. Open your pages in a private window of your browser, as your visitors see them: if you see an error, it needs fixing on your site.',
      ],
      'files refused' => [
        'SCAN_SITE_REFUSED_REQUESTS',
        'Your site refused files of its own pages, though the check asked for no more than a browser does: it limits its visitors.',
      ],
      'a password' => [
        'SCAN_SERVER_PASSWORD_REQUIRED',
        'Your server asks for a password before showing the pages. Save its username and password in the workspace settings of Delta-QA.',
      ],
      'a private network asked by a page' => [
        'SCAN_LOCAL_ACCESS_NOT_ALLOWED',
        'A page of your site requested an address of a private network, which Delta-QA cannot open. If your site needs it, ask your team to make it reachable from the Internet.',
      ],
      'a private site' => [
        'SITE_LOCAL_ACCESS_NOT_ALLOWED',
        'Your site is protected by your network: Delta-QA cannot reach it from the Internet. To use Delta-QA securely on this site, contact support@delta-qa.com for an On-Premise installation.',
      ],
      'a code the module does not know' => [
        'SCAN_NEW_REASON',
        'If it happens again, write to support@delta-qa.com with this reference: T-1.',
      ],
    ];
  }

  /**
   * The latest check failed: said with its reason, and what to do.
   *
   * @dataProvider reasons
   */
  #[DataProvider('reasons')]
  public function testFailedChecks(string $code, string $reason): void {
    self::assertSame(
      "Delta-QA could not finish the latest check of your site. $reason Choose \"Check now\" to run it again.",
      Messages::plain($this->messages()->failedCheck($code, 'T-1')),
    );
  }

  /**
   * A check a person cancelled is no failure: said as such, no reference.
   */
  public function testCancelled(): void {
    self::assertSame('The latest check was cancelled. Choose "Check now" to run it again.', Messages::plain($this->messages()->failedCheck(NULL, NULL)));
  }

  /**
   * Software without a version: the first five by their name.
   */
  public function testWithoutVersion(): void {
    $names = ['Shop', 'Blog', 'Forum', 'Events', 'Gallery', 'Newsletter'];

    self::assertStringContainsString('give no version: Shop, Blog, Forum, Events, Gallery and others. After', Messages::plain($this->messages()->withoutVersion($names)));
    self::assertStringContainsString('give no version: Shop, Blog, Forum, Events, Gallery. After', Messages::plain($this->messages()->withoutVersion(array_slice($names, 0, 5))));
  }

  /**
   * An error gives its code; one without a reference does not promise it.
   */
  public function testErrors(): void {
    self::assertSame(
      'The connection did not go through (invalid_scope). Choose "Connect to Delta-QA" again. If it fails again, write to support@delta-qa.com with this code.',
      Messages::plain($this->messages()->of(new OAuthErrorException('invalid_scope', NULL))),
    );
    self::assertSame('Delta-QA answered with an error (NEW_CODE).', Messages::plain($this->messages()->reason(new Failure(FailureKind::Refused, 'NEW_CODE'))));
  }

  /**
   * A failure the module does not know is a bug: raised, never hidden.
   */
  public function testNeverHidden(): void {
    $this->expectException(\LogicException::class);

    $this->messages()->of(new \LogicException('a bug'));
  }

}
