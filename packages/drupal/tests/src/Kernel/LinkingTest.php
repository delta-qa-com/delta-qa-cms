<?php

declare(strict_types=1);

namespace Drupal\Tests\delta_qa\Kernel;

use Drupal\delta_qa\CmsCore\Exception\OAuthErrorException;
use Drupal\delta_qa\CmsCore\Exception\SiteNotFoundException;
use Drupal\delta_qa\Exception\NoAuthorizationUnderWayException;
use Drupal\delta_qa\Exception\ReturnAddressRefusedException;
use Drupal\delta_qa\Linking;
use Drupal\delta_qa\StateConnectionStore;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/**
 * The connection in one window: the requests the module sends, what it keeps.
 *
 * @group delta_qa
 */
#[Group('delta_qa')]
#[RunTestsInSeparateProcesses]
final class LinkingTest extends DeltaQaKernelTestBase {

  /**
   * The connection of the module.
   */
  private function linking(): Linking {
    return $this->service('delta_qa.linking', Linking::class);
  }

  /**
   * Starts a connection for user 7.
   *
   * @return array<array-key, mixed>
   *   The query of the address the window opens.
   */
  private function started(): array {
    $this->answerTheServer();
    $this->delta()->answer(201, ['client_id' => 'client-1']);
    $url = $this->linking()->start(7);
    self::assertStringStartsWith(self::APP . '/oauth/authorize?', $url);
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
    return $query;
  }

  /**
   * The token Delta-QA gives for the code.
   */
  private function answerTheToken(): void {
    $this->delta()->answer(200, [
      'access_token' => 'dqo_access-of-the-test',
      'refresh_token' => 'dqr_refresh-of-the-test',
      'token_type' => 'Bearer',
      'expires_in' => 900,
    ]);
  }

  /**
   * One window: the site is registered, created, given its pages, verified.
   */
  public function testLinksTheSiteInOneWindow(): void {
    $query = $this->started();
    self::assertSame('http://localhost/admin/config/services/delta-qa/return', $query['redirect_uri']);
    self::assertSame(self::API, $query['resource']);
    self::assertSame('S256', $query['code_challenge_method']);
    $this->answerTheToken();
    $this->delta()->answer(201, ['id' => 's-1']);
    $this->delta()->answer(204);
    $this->delta()->answer(202, ['id' => 'v-1']);

    $this->linking()->complete(7, ['code' => 'code-1', 'state' => $query['state'], 'iss' => self::APP]);

    self::assertSame([
      'GET /.well-known/oauth-authorization-server',
      'POST /oauth/register',
      'POST /oauth/token',
      'POST /api/cms/v1/sites',
      'PUT /api/cms/v1/sites/s-1/pages',
      'POST /api/cms/v1/sites/s-1/verifications',
    ], $this->delta()->calls());
    self::assertSame([
      'url' => 'http://localhost/',
      'name' => 'Bougies de Meaux',
      'cms' => 'DRUPAL',
      'cmsVersion' => \Drupal::VERSION,
      'language' => 'en',
      'timezone' => 'Europe/Paris',
    ], $this->delta()->bodyOf('POST /api/cms/v1/sites'));
    self::assertSame([['url' => 'http://localhost/', 'origin' => 'EXTENSION', 'pageType' => 'Home page']], $this->delta()->bodyOf('PUT /api/cms/v1/sites/s-1/pages'));
    self::assertSame(['id' => 's-1', 'url' => 'http://localhost/'], $this->linking()->linkedSite());
    $kept = $this->state()->get(StateConnectionStore::KEY);
    self::assertIsString($kept);
    self::assertStringNotContainsString('dqo_access-of-the-test', $kept);
    self::assertStringNotContainsString('dqo_access-of-the-test', serialize($this->container->get('request_stack')->getSession()->all()));
  }

  /**
   * A site Delta-QA already holds keeps the pages a person chose.
   */
  public function testSiteFoundAgainKeepsItsPages(): void {
    $query = $this->started();
    $this->answerTheToken();
    $this->delta()->answer(200, ['id' => 's-1']);
    $this->delta()->answer(200, [
      ['url' => 'http://localhost/shop', 'origin' => 'PERSON', 'addedAt' => '2026-12-01T10:00:00Z'],
    ]);

    $this->linking()->complete(7, ['code' => 'code-1', 'state' => $query['state'], 'iss' => self::APP]);

    self::assertSame('GET /api/cms/v1/sites/s-1/pages', $this->delta()->calls()[4]);
    self::assertCount(5, $this->delta()->calls());
  }

  /**
   * A site in plain http is refused before the window opens.
   */
  public function testRefusesAnAdminInPlainHttp(): void {
    $request = Request::create('http://shop.example/admin/config/services/delta-qa');
    $request->setSession(new Session(new MockArraySessionStorage()));
    $this->container->get('request_stack')->push($request);
    $this->container->get('router.request_context')->fromRequest($request);

    $this->expectException(ReturnAddressRefusedException::class);
    try {
      $this->linking()->start(7);
    }
    finally {
      self::assertSame([], $this->delta()->calls());
    }
  }

  /**
   * The person said no: nothing is linked.
   */
  public function testTheCancelledWindowLinksNothing(): void {
    $query = $this->started();

    try {
      $this->linking()->complete(7, ['error' => 'access_denied', 'state' => $query['state']]);
      self::fail('A refusal must raise');
    }
    catch (OAuthErrorException $refused) {
      self::assertSame('access_denied', $refused->error);
    }
    self::assertNull($this->linking()->linkedSite());
    self::assertNull($this->state()->get(StateConnectionStore::KEY));
  }

  /**
   * A window that comes back to someone else, or twice, is refused.
   */
  public function testTheWindowComesBackOnlyOnceToItsPerson(): void {
    $query = $this->started();

    try {
      $this->linking()->complete(8, ['code' => 'code-1', 'state' => $query['state']]);
      self::fail('Another person must be refused');
    }
    catch (NoAuthorizationUnderWayException) {
    }
    $this->expectException(NoAuthorizationUnderWayException::class);
    $this->linking()->complete(7, ['code' => 'code-1', 'state' => $query['state']]);
  }

  /**
   * A site deleted in Delta-QA is forgotten here, and the page says it.
   */
  public function testSiteDeletedInDeltaQaIsForgotten(): void {
    $this->linked();
    $this->refuse(404, 'SITE_NOT_FOUND');

    try {
      $this->linking()->verifyNow();
      self::fail('A site deleted must raise');
    }
    catch (SiteNotFoundException) {
    }

    self::assertNull($this->linking()->linkedSite());
    self::assertTrue($this->linking()->unlinkedByDeltaQa());
    self::assertNotNull($this->state()->get(StateConnectionStore::KEY), 'The connection is kept: the site connects again in one window');
  }

}
