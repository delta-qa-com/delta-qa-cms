<?php

declare(strict_types=1);

namespace Drupal\Tests\delta_qa\Kernel;

use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\Session\AnonymousUserSession;
use Drupal\Core\Update\UpdateHookRegistry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The button "Connect to Delta-QA": one gesture, one window, no key to copy.
 *
 * @group delta_qa
 */
#[Group('delta_qa')]
#[RunTestsInSeparateProcesses]
final class ConnectTest extends DeltaQaKernelTestBase {

  private const TOO_LATE = 'The connection took too long, or was opened twice. Choose "Connect to Delta-QA" again, and finish in the window within 15 minutes.';

  /**
   * Before the site is connected: one gesture, at the address it is made for.
   */
  public function testOneGesture(): void {
    $this->page();

    $this->assertSession()->pageTextContains('A window opens: sign in, or create your free account. No key to copy.');
    $this->assertSession()->pageTextContains('Delta-QA will check the site visitors open at https://gooddeal.example/. If this is not the address of your site, open this page at the right address first.');
    $this->assertSession()->elementsCount('css', '.button--primary', 1);
    $this->assertSession()->elementTextEquals('css', '[data-delta-qa-connect]', 'Connect to Delta-QA');
    $this->assertSession()->statusMessageNotExists();
    self::assertSame([], $this->deltaQa->calls);
  }

  /**
   * A site in plain http says it, and offers no window that would be refused.
   */
  public function testPlainHttp(): void {
    $this->at = 'http://gooddeal.example';
    $refusal = 'Delta-QA can connect a site only when its admin opens in HTTPS, at an address that starts with https://. Ask your host to turn on HTTPS, then come back to this page. If this page already opens at https:// in your browser, a proxy in front of your site receives HTTPS without telling Drupal: ask your host to declare this proxy in settings.php (reverse_proxy).';

    $this->page();

    $this->assertSession()->pageTextContains($refusal);
    $this->assertSession()->elementNotExists('css', '[data-delta-qa-connect]');

    $this->at = self::SITE;
    $this->page();
    $connect = $this->attributeOf('data-delta-qa-connect', 'href');
    $this->at = 'http://gooddeal.example';
    self::assertSame('', $this->sentTo($connect), 'Nor does it open one from a page shown before');
    $this->assertPageSays($refusal, 'error');
    self::assertSame([], $this->deltaQa->calls);
  }

  /**
   * On the computer of a developer, http is accepted: Delta-QA comes back.
   */
  public function testThisComputer(): void {
    $this->at = 'http://localhost:8080';

    self::assertSame('http://localhost:8080/admin/config/services/delta-qa/return', $this->queryOfTheWindow()['redirect_uri']);
  }

  /**
   * The home pages a site may name.
   *
   * @return array<string, array{string, bool}>
   *   The page, and whether a visitor can open it.
   */
  public static function homePages(): array {
    return [
      'open to everyone' => ['/user/login', TRUE],
      'of the admin' => ['/admin/config', FALSE],
      'gone' => ['/nowhere', FALSE],
      'none' => ['', FALSE],
    ];
  }

  /**
   * A home page visitors cannot open: said before the person connects the site.
   *
   * @dataProvider homePages
   */
  #[DataProvider('homePages')]
  public function testHomePage(string $page, bool $open): void {
    $this->config('system.site')->set('page.front', $page)->save();

    $this->page();

    if ($open) {
      $this->assertSession()->statusMessageNotExists();
    }
    else {
      $this->assertSession()->statusMessageContains('Visitors cannot open the home page of this site: Delta-QA would find an error there. First choose a page open to everyone in Configuration > System > Basic site settings.', 'warning');
    }
    $this->assertSession()->elementExists('css', '[data-delta-qa-connect]');
  }

  /**
   * Closed for its maintenance, a site is connected once visitors see it.
   *
   * Without a first check, its first update would be compared with nothing.
   */
  public function testInMaintenance(): void {
    $said = 'This site is in maintenance mode: Delta-QA would only see its maintenance page. First turn this mode off in Configuration > Development > Maintenance mode.';
    $this->signsIn([...self::ADMINISTRATOR, 'access site in maintenance mode']);
    $this->page();
    $connect = $this->attributeOf('data-delta-qa-connect', 'href');
    $agrees = $this->deltaQa->agrees($this->sentTo($connect));
    $calls = $this->deltaQa->calls;
    $this->drupalState()->set('system.maintenance_mode', TRUE);

    // The window opened before comes back, a page shown before opens another.
    self::assertStringContainsString('data-delta-qa-done', $this->comesBack($agrees));
    $this->assertPageSays($said, 'error');
    self::assertSame('', $this->sentTo($connect));
    $this->assertPageSays($said, 'error');
    $page = $this->page();
    self::assertSame(1, substr_count(html_entity_decode($page, ENT_QUOTES), $said));
    $this->assertSession()->elementNotExists('css', '[data-delta-qa-connect]');
    self::assertSame($calls, $this->deltaQa->calls);

    $this->drupalState()->set('system.maintenance_mode', FALSE);
    $this->connect();
    self::assertTrue($this->deltaQa->isChecking());
  }

  /**
   * Nor is it connected again: its connection of before stays.
   */
  public function testConnectedAgainInMaintenance(): void {
    $this->signsIn([...self::ADMINISTRATOR, 'access site in maintenance mode']);
    $this->connected();
    $this->page();
    $again = $this->attributeOf('data-delta-qa-connect', 'href');
    $kept = $this->kept();
    $this->drupalState()->set('system.maintenance_mode', TRUE);

    self::assertSame('', $this->sentTo($again));

    self::assertSame($kept, $this->kept());
    $this->assertPageSays('First turn this mode off in Configuration > Development > Maintenance mode.', 'error');
  }

  /**
   * Database updates that wait hide the site from no visitor.
   */
  public function testBeforeDatabaseUpdates(): void {
    $this->service('update.update_hook_registry', UpdateHookRegistry::class)->setInstalledVersion('delta_qa_test_token', 10000);

    $this->connect();

    self::assertTrue($this->deltaQa->isChecking());
  }

  /**
   * The window opens the authorization of Delta-QA; what it needs is sealed.
   */
  public function testOpensTheWindow(): void {
    $query = $this->queryOfTheWindow();

    self::assertSame(self::SITE . self::PAGE . '/return', $query['redirect_uri']);
    self::assertSame(self::APP . '/api/cms/v1', $query['resource']);
    self::assertSame('S256', $query['code_challenge_method']);
    self::assertSame(['drupal', 'plugin', 'drupal', 'connect'], [
      $query['utm_source'],
      $query['utm_medium'],
      $query['utm_campaign'],
      $query['utm_content'],
    ]);
    self::assertSame(['description', 'register'], $this->deltaQa->calls);
    self::assertIsString($query['client_id']);
    $pending = $this->session->get('delta_qa.pending');
    self::assertIsArray($pending);
    self::assertIsString($pending['sealed']);
    self::assertStringNotContainsString($query['client_id'], $pending['sealed'] . base64_decode($pending['sealed'], TRUE));
  }

  /**
   * The return creates the site, gives it its pages and checks it.
   */
  public function testConnects(): void {
    $window = $this->connect();

    self::assertStringContainsString('data-delta-qa-done data-delta-qa-settings="' . self::PAGE . '"', $window);
    self::assertStringContainsString('/js/delta_qa.return.js" defer></script>', $window);
    $this->assertSession()->responseHeaderContains('Cache-Control', 'no-store');
    $this->assertSession()->responseHeaderEquals('Referrer-Policy', 'no-referrer');
    self::assertSame(['description', 'register', 'token', 'POST /sites', 'PUT pages', 'GET site', 'POST verifications'], $this->deltaQa->calls);
    self::assertSame([
      'name' => 'GoodDeal',
      'cms' => 'DRUPAL',
      'cmsVersion' => \Drupal::VERSION,
      'language' => 'en',
      'timezone' => 'Europe/Paris',
    ], $this->deltaQa->declared);
    self::assertSame(['https://gooddeal.example/'], $this->deltaQa->pages);
    self::assertTrue($this->deltaQa->isChecking());

    $this->assertPageSays('This site is connected to Delta-QA: gooddeal.example.', 'status');
    $this->assertSession()->linkByHrefExists(self::APP . '/sites?' . self::CAMPAIGN . 'see-site');
    $this->assertSession()->statusMessageNotExists('warning');
    $this->assertSession()->statusMessageNotExists('error');
    self::assertSame([], $this->log->getArrayCopy());
  }

  /**
   * The tokens are kept sealed: a copy of the database does not give them.
   */
  public function testTokensSealed(): void {
    $this->connect();

    $kept = $this->kept()['delta_qa.connection'];
    self::assertIsString($kept);
    self::assertDoesNotMatchRegularExpression('/access-|refresh-|client-/', $kept . base64_decode($kept, TRUE));
  }

  /**
   * The person cancels in the window: said once, nothing is created nor kept.
   */
  public function testCancelled(): void {
    $state = $this->deltaQa->agrees($this->window())['state'];

    $window = $this->comesBack(['error' => 'access_denied', 'state' => $state, 'iss' => self::APP]);

    self::assertStringNotContainsString('cancelled', $window, 'The page that stays says it, not the window that closes');
    $this->assertPageSays('You cancelled the connection: nothing changed. Choose "Connect to Delta-QA" when you are ready.', 'error');
    $this->page();
    $this->assertSession()->statusMessageNotExists();
    self::assertSame(['description', 'register'], $this->deltaQa->calls);
    self::assertSame([], $this->kept());
  }

  /**
   * A return no one started, too late or second, changes nothing.
   */
  public function testNoWindowOpen(): void {
    $this->comesBack(['code' => 'a-code', 'state' => 'forged']);
    $this->assertPageSays(self::TOO_LATE, 'error');

    $answer = $this->deltaQa->agrees($this->window());
    $this->clock->pass(901);
    $this->comesBack($answer);
    $this->assertPageSays(self::TOO_LATE, 'error');

    $this->window();
    $this->visit(self::PAGE . '/return?code=a-code&state[]=forged');
    $this->assertPageSays(self::TOO_LATE, 'error');

    $answer = $this->deltaQa->agrees($this->window());
    $this->setSetting('hash_salt', 'another-salt');
    $this->comesBack($answer);
    $this->assertPageSays(self::TOO_LATE, 'error');
    self::assertNotContains('token', $this->deltaQa->calls);

    $address = $this->window();
    $this->clock->pass(900);
    $answer = $this->deltaQa->agrees($address);
    $this->comesBack($answer);
    $calls = $this->deltaQa->calls;
    $this->comesBack($answer);
    $this->assertPageSays(self::TOO_LATE, 'error');
    $this->assertSession()->statusMessageContains('This site is connected to Delta-QA', 'status');
    self::assertSame($calls, $this->deltaQa->calls);
  }

  /**
   * Beyond the plan, the site is not connected, its access withdrawn.
   */
  public function testBeyondThePlan(): void {
    $this->deltaQa->refuse('POST /sites', 402, 'PLAN_LIMIT_REACHED', params: ['limit' => 'SCENARIOS']);

    $this->connect();

    $this->assertPageSays('Your Delta-QA plan does not allow another site: each site counts as a journey. Move to a higher plan in Delta-QA, then choose "Connect to Delta-QA" again.', 'error');
    $this->assertSession()->elementExists('css', '[data-delta-qa-connect]');
    self::assertSame([], $this->deltaQa->grants);
  }

  /**
   * Connected, though its first check could not start: both are said.
   */
  public function testFirstCheckRefused(): void {
    $this->deltaQa->refuse('POST verifications', 402, 'PLAN_LIMIT_REACHED', params: ['limit' => 'CHECKPOINTS']);

    $this->connect();

    $this->assertPageSays("This site is connected, but its first check could not start. This month's checkpoints are used up: checks resume on the 1st of next month, or as soon as you move to a higher plan.", 'warning');
    $this->assertSession()->statusMessageContains('This site is connected to Delta-QA', 'status');
  }

  /**
   * The module installed again finds its site, with the pages a person set.
   */
  public function testInstalledAgain(): void {
    $this->connected();
    $this->deltaQa->pages = ['https://gooddeal.example/contact'];
    $this->drupalState()->deleteMultiple(array_keys($this->kept()));

    $this->connect();

    self::assertSame(['https://gooddeal.example/contact'], $this->deltaQa->pages);
    self::assertFalse($this->deltaQa->isChecking());
    $this->assertPageSays('This site is connected to Delta-QA', 'status');
  }

  /**
   * What cannot be done before the window opens is said, and it closes.
   */
  public function testTheWindowCannotOpen(): void {
    $this->config('system.date')->set('timezone.default', '')->save();
    self::assertSame('', $this->window());
    self::assertStringContainsString('data-delta-qa-done', $this->getSession()->getPage()->getContent());
    $this->assertPageSays('Delta-QA needs the time zone of this site. In Configuration > Regional settings, choose a default time zone, save, then choose "Connect to Delta-QA" again.', 'error');
    self::assertSame([], $this->deltaQa->calls);

    $this->config('system.date')->set('timezone.default', 'Europe/Paris')->save();
    $this->deltaQa->cut('description');
    self::assertSame('', $this->window());
    $this->assertPageSays('Delta-QA could not be reached. Your site is not affected: try again in a few minutes.', 'error');
  }

  /**
   * Only a person who administers the site connects it, from its own page.
   */
  public function testAdministratorsOnly(): void {
    $this->page();
    $connect = $this->attributeOf('data-delta-qa-connect', 'href');
    $this->visit(self::PAGE . '/connect');
    $this->assertSession()->statusCodeEquals(403);

    $this->signsIn(['access administration pages']);
    foreach (['', '/connect', '/return?again=1', '/status', '/photo'] as $page) {
      $this->visit(self::PAGE . $page);
      $this->assertSession()->statusCodeEquals(403);
    }
    $this->visit($connect);
    $this->assertSession()->statusCodeEquals(403);
    self::assertSame([], $this->deltaQa->calls);
  }

  /**
   * A site that sends its cookies to its own pages only is connected too.
   *
   * With cookie_samesite: Strict in services.yml, the browser that comes back
   * from Delta-QA sends no session: this page, of the site, opens the address
   * again, and the browser sends it.
   */
  public function testStrictCookies(): void {
    $answer = $this->deltaQa->agrees($this->window());
    $person = $this->service('current_user', AccountProxyInterface::class)->getAccount();
    $calls = $this->deltaQa->calls;

    $this->setCurrentUser(new AnonymousUserSession());
    $page = $this->comesBack($answer + ['error_description' => '"><script>alert(1)</script>']);

    $this->assertSession()->statusCodeEquals(200);
    self::assertStringNotContainsString('<script', $page);
    self::assertStringContainsString('no-store', (string) $this->getSession()->getResponseHeader('Cache-Control'));
    self::assertSame('no-referrer', $this->getSession()->getResponseHeader('Referrer-Policy'));
    self::assertSame($calls, $this->deltaQa->calls);
    $refresh = $this->getSession()->getPage()->find('css', 'meta[http-equiv="refresh"]')?->getAttribute('content');
    self::assertStringStartsWith('0;url=' . self::PAGE . '/return?', (string) $refresh);
    $again = substr((string) $refresh, strlen('0;url='));
    self::assertSame($again, $this->getSession()->getPage()->findLink('Back to the Delta-QA page')?->getAttribute('href'));

    $this->visit($again);
    $this->assertSession()->statusCodeEquals(403);

    $this->setCurrentUser($person);
    $this->visit($again);
    $this->assertSession()->elementExists('css', '[data-delta-qa-done]');
    $this->assertPageSays('This site is connected to Delta-QA', 'status');
  }

  /**
   * The address the window opens, by its query.
   *
   * @return array<array-key, mixed>
   *   Its parameters.
   */
  private function queryOfTheWindow(): array {
    $address = $this->window();
    self::assertStringStartsWith(self::APP . '/api/oauth/authorize?', $address);
    parse_str((string) parse_url($address, PHP_URL_QUERY), $query);
    return $query;
  }

}
