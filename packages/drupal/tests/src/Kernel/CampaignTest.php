<?php

declare(strict_types=1);

namespace Drupal\Tests\delta_qa\Kernel;

use Drupal\delta_qa\CmsCore\Endpoint;
use Drupal\Core\Render\RendererInterface;
use Drupal\Core\Routing\RouteObjectInterface;
use Drupal\Core\Routing\TrustedRedirectResponse;
use Drupal\delta_qa\AdminDisplay;
use Drupal\delta_qa\Controller\LinkController;
use Drupal\delta_qa\Linking;
use Drupal\delta_qa\PendingJudgement;
use Drupal\Tests\HttpKernelUiHelperTrait;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Route;

/**
 * Each link to the service of Delta-QA says the module, and where it stands.
 *
 * @group delta_qa
 */
#[Group('delta_qa')]
#[RunTestsInSeparateProcesses]
final class CampaignTest extends DeltaQaKernelTestBase {

  use HttpKernelUiHelperTrait;
  use UserCreationTrait;

  private const SAAS = Endpoint::SAAS_URL;

  private const CAMPAIGN = 'utm_source=drupal&utm_medium=plugin&utm_campaign=drupal&utm_content=';

  private const VERIFICATION = self::SAAS . '/sites/s-1/verifications/v-1';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->setSetting('delta_qa_app_url', self::SAAS);
    $this->installEntitySchema('user');
    $this->setCurrentUser($this->createUser(['administer site configuration']));
  }

  /**
   * The site linked to the service of Delta-QA.
   */
  private function linkedToTheService(): void {
    $this->linked();
    $this->state()->set(Linking::SITE_KEY, [
      'id' => 's-1',
      'url' => 'http://localhost/',
      'api' => self::SAAS . '/api/cms/v1',
    ]);
  }

  /**
   * The site as the service holds it, its last verification as given.
   *
   * @param array<string, mixed> $more
   *   What the site carries more.
   */
  private function deltaAnswersTheSite(array $more): void {
    $site = self::site(NULL);
    $this->delta()->answer(200, $site + $more);
  }

  /**
   * The last verification of the site, on the service.
   *
   * @return array<string, mixed>
   *   The verification, as the API answers it.
   */
  private static function verification(int $pendingPages): array {
    return [
      'id' => 'v-1',
      'completedAt' => '2026-12-20T14:32:00Z',
      'pendingPages' => $pendingPages,
      'url' => self::VERIFICATION,
      'launches' => [],
    ];
  }

  /**
   * The controller of the window and of the script of the page.
   */
  private function controller(): LinkController {
    return LinkController::create($this->container);
  }

  /**
   * The window opens the authorization of Delta-QA, which says the module.
   */
  public function testConnect(): void {
    $this->delta()->answer(200, [
      'issuer' => self::SAAS,
      'authorization_endpoint' => self::SAAS . '/oauth/authorize',
      'token_endpoint' => self::SAAS . '/oauth/token',
      'registration_endpoint' => self::SAAS . '/oauth/register',
      'code_challenge_methods_supported' => ['S256'],
    ]);
    $this->delta()->answer(201, ['client_id' => 'client-1']);

    $response = $this->controller()->connect();

    self::assertInstanceOf(TrustedRedirectResponse::class, $response);
    self::assertStringStartsWith(self::SAAS . '/oauth/authorize?response_type=code&client_id=client-1&', $response->getTargetUrl());
    self::assertStringEndsWith('&' . self::CAMPAIGN . 'connect', $response->getTargetUrl());
  }

  /**
   * « See in Delta-QA », beside the name of the linked site.
   */
  public function testSeeSite(): void {
    $this->linkedToTheService();
    $this->deltaAnswersTheSite([]);

    $this->drupalGet('admin/config/services/delta-qa');

    $this->assertSession()->linkByHrefExists(self::SAAS . '/sites?' . self::CAMPAIGN . 'see-site');
  }

  /**
   * The verification once done; the sites when it could not finish.
   */
  public function testStatus(): void {
    $this->linkedToTheService();
    $this->deltaAnswersTheSite(['lastVerification' => self::verification(0)]);
    self::assertSame(self::VERIFICATION . '?' . self::CAMPAIGN . 'see-verification', $this->linkOfTheStatus());

    $failed = ['id' => 'v-2', 'launchedAt' => '2026-12-20T14:32:00Z', 'ticket' => 'T-1'];
    $this->deltaAnswersTheSite(['lastFailedVerification' => $failed]);
    self::assertSame(self::SAAS . '/sites?' . self::CAMPAIGN . 'see-failed-verification', $this->linkOfTheStatus());
  }

  /**
   * The link the script of the page shows with the state of the site.
   */
  private function linkOfTheStatus(): mixed {
    $content = $this->controller()->status()->getContent();
    self::assertIsString($content);
    $answer = json_decode($content, TRUE, 8, JSON_THROW_ON_ERROR);
    self::assertIsArray($answer);
    return $answer['link'] ?? NULL;
  }

  /**
   * The message of the admin links to the verification that waits.
   */
  public function testNotice(): void {
    $this->linkedToTheService();
    $request = Request::create('/admin/config');
    $request->attributes->set(RouteObjectInterface::ROUTE_OBJECT, new Route('/admin/config', [], [], ['_admin_route' => TRUE]));
    $request->setSession($this->container->get('request_stack')->getSession());
    $this->container->get('request_stack')->push($request);
    $this->deltaAnswersTheSite(['lastVerification' => self::verification(1)]);
    $this->service('delta_qa.judgement', PendingJudgement::class)->refresh();

    $top = [];
    $this->service('delta_qa.admin_display', AdminDisplay::class)->pageTop($top);
    $rendered = (string) $this->service('renderer', RendererInterface::class)->renderInIsolation($top);

    self::assertStringContainsString('href="' . htmlspecialchars(self::VERIFICATION . '?' . self::CAMPAIGN . 'notice') . '"', $rendered);
  }

}
