<?php

declare(strict_types=1);

namespace Drupal\Tests\delta_qa\Kernel;

use Drupal\delta_qa\CmsCore\OAuth\Connection;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\State\StateInterface;
use Drupal\delta_qa\Linking;
use Drupal\delta_qa\StateConnectionStore;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\delta_qa\Support\FakeSoftware;
use Drupal\Tests\delta_qa\Support\FakeTransport;

/**
 * Drupal with the module, Delta-QA simulated by a fake transport.
 */
abstract class DeltaQaKernelTestBase extends KernelTestBase {

  protected const APP = 'https://app.delta-qa.test';

  protected const API = self::APP . '/api/cms/v1';

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'delta_qa'];

  /**
   * {@inheritdoc}
   */
  public function register(ContainerBuilder $container): void {
    parent::register($container);
    $container->register('delta_qa.transport', FakeTransport::class);
    $container->register('delta_qa.software', FakeSoftware::class);
  }

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->setSetting('delta_qa_app_url', self::APP);
    $this->installConfig(['system']);
    $this->config('system.site')->set('name', 'Bougies de Meaux')->save();
    $this->config('system.date')->set('timezone.default', 'Europe/Paris')->save();
    $this->container->get('router.builder')->rebuild();
  }

  /**
   * Delta-QA as the test answers it.
   */
  protected function delta(): FakeTransport {
    return $this->service('delta_qa.transport', FakeTransport::class);
  }

  /**
   * The software of the site, as the test sets it.
   */
  protected function software(): FakeSoftware {
    return $this->service('delta_qa.software', FakeSoftware::class);
  }

  /**
   * A service of the module, of its class.
   *
   * @param string $id
   *   The service.
   * @param class-string<T> $class
   *   Its class.
   *
   * @return T
   *   The service.
   *
   * @template T of object
   */
  protected function service(string $id, string $class): object {
    $service = $this->container->get($id);
    self::assertInstanceOf($class, $service);
    return $service;
  }

  /**
   * The state of Drupal.
   */
  protected function state(): StateInterface {
    return $this->service('state', StateInterface::class);
  }

  /**
   * The site linked, as a connection left it.
   */
  protected function linked(): void {
    $this->service('delta_qa.connection_store', StateConnectionStore::class)
      ->save(new Connection('client-1', 'dqo_access-of-the-test', 'dqr_refresh-of-the-test', new \DateTimeImmutable('+1 hour')));
    $this->state()->set(Linking::SITE_KEY, ['id' => 's-1', 'url' => 'http://localhost/', 'api' => self::API]);
  }

  /**
   * The description of the authorization server.
   */
  protected function answerTheServer(): void {
    $this->delta()->answer(200, [
      'issuer' => self::APP,
      'authorization_endpoint' => self::APP . '/oauth/authorize',
      'token_endpoint' => self::APP . '/oauth/token',
      'registration_endpoint' => self::APP . '/oauth/register',
      'revocation_endpoint' => self::APP . '/oauth/revoke',
      'code_challenge_methods_supported' => ['S256'],
      'authorization_response_iss_parameter_supported' => TRUE,
    ]);
  }

  /**
   * A refusal of the CMS API.
   */
  protected function refuse(int $status, string $code): void {
    $this->delta()->answer($status, [
      'code' => $code,
      'message' => 'Refused by the test.',
      'params' => new \stdClass(),
      'ticket' => 'T-42',
    ]);
  }

  /**
   * The site as Delta-QA holds it.
   *
   * @param int|null $pendingPages
   *   The pages of its last verification that wait for a judgement; null when
   *   it was never verified.
   * @param list<string> $launches
   *   The updates that launched its last verification.
   *
   * @return array<string, mixed>
   *   The site, as the API answers it.
   */
  protected static function site(?int $pendingPages, array $launches = []): array {
    $site = [
      'id' => 's-1',
      'url' => 'http://localhost/',
      'name' => 'Bougies de Meaux',
      'cms' => 'DRUPAL',
      'cmsVersion' => \Drupal::VERSION,
      'language' => 'en',
      'timezone' => 'Europe/Paris',
      'autoVerify' => ['core' => TRUE, 'extensions' => TRUE, 'theme' => FALSE],
    ];
    if ($pendingPages !== NULL) {
      $site['lastVerification'] = [
        'id' => 'v-1',
        'completedAt' => '2026-12-20T14:32:00Z',
        'pendingPages' => $pendingPages,
        'url' => self::APP . '/sites/s-1/verifications/v-1',
        'launches' => $launches,
      ];
    }
    return $site;
  }

}
