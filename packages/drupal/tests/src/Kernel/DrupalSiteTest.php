<?php

declare(strict_types=1);

namespace Drupal\Tests\delta_qa\Kernel;

use Drupal\delta_qa\DrupalSite;
use Drupal\language\ConfigurableLanguageManagerInterface;
use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\path_alias\Entity\PathAlias;
use Drupal\user\Entity\Role;
use Drupal\user\RoleInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;

/**
 * What the site declares of itself: its address, its language, its name.
 *
 * @group delta_qa
 */
#[Group('delta_qa')]
#[RunTestsInSeparateProcesses]
final class DrupalSiteTest extends DeltaQaKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['language', 'field', 'filter', 'text', 'node'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['language']);
    ConfigurableLanguage::createFromLangcode('fr')->save();
    $this->config('system.site')->set('default_langcode', 'fr')->save();
  }

  /**
   * How the site tells its languages apart.
   *
   * @param 'domain'|'path_prefix' $source
   *   What tells them apart.
   * @param array<string, string> $languages
   *   What each has, by its code.
   */
  private function languages(string $source, array $languages): void {
    $this->config('language.negotiation')
      ->set('url', ['source' => $source, $source === 'domain' ? 'domains' : 'prefixes' => $languages])
      ->save();
    $this->config('language.types')->set('negotiation.language_interface.enabled', ['language-url' => 0])->save();
    $this->container->get('kernel')->rebuildContainer();
    $this->container = \Drupal::getContainer();
    $this->mink = NULL;
  }

  /**
   * What the module says of the site, asked at an address.
   *
   * @return array{string, string}
   *   The address that tells it from its copies, and the one visitors open.
   */
  private function asked(Request $request): array {
    return $this->answers($request, function (): array {
      $site = $this->service('delta_qa.site', DrupalSite::class);
      return [$site->address(), $site->url()];
    });
  }

  /**
   * The language of the site and its version, not those of the person.
   */
  public function testDeclarations(): void {
    $this->config('system.site')->set('name', " <b>GoodDeal</b>, today's deals & more ")->save();

    $this->connect();

    self::assertSame([
      'name' => "GoodDeal, today's deals & more",
      'cms' => 'DRUPAL',
      'cmsVersion' => \Drupal::VERSION,
      'language' => 'fr',
      'timezone' => 'Europe/Paris',
    ], $this->deltaQa->declared);
  }

  /**
   * A site without a name is named by its host.
   */
  public function testWithoutName(): void {
    $this->config('system.site')->set('name', ' ')->save();

    $this->connect();

    self::assertSame('gooddeal.example', $this->deltaQa->declared['name']);
  }

  /**
   * Its name is the one of its default language, whatever the person reads.
   */
  public function testNameOfEachLanguage(): void {
    $this->languages('domain', ['fr' => 'gooddeal.example', 'en' => 'en.gooddeal.example']);
    $languages = $this->service('language_manager', ConfigurableLanguageManagerInterface::class);
    $languages->getLanguageConfigOverride('fr', 'system.site')->set('name', 'GoodDeal France')->save();
    $this->at = 'https://en.gooddeal.example';

    $this->connect();

    self::assertSame('GoodDeal France', $this->deltaQa->declared['name']);
    $languages->setConfigOverrideLanguage($languages->getLanguage('en'));
    $this->service('delta_qa.site', DrupalSite::class)->declarations();
    self::assertSame('en', $languages->getConfigOverrideLanguage()->getId(), 'The page goes on in the language of the person');
  }

  /**
   * So is its home page: the one Delta-QA opens.
   */
  public function testHomePageOfEachLanguage(): void {
    $this->languages('domain', ['fr' => 'gooddeal.example', 'en' => 'en.gooddeal.example']);
    $this->config('system.site')->set('page.front', '/admin/config')->save();
    $this->service('language_manager', ConfigurableLanguageManagerInterface::class)
      ->getLanguageConfigOverride('fr', 'system.site')
      ->set('page.front', '/user/login')
      ->save();
    $this->at = 'https://en.gooddeal.example';

    $this->page();

    $this->assertSession()->statusMessageNotExists();
  }

  /**
   * Its home page may be named by an alias: the one of its default language.
   *
   * It is the home page only, whatever the language of the person: the content
   * behind it is not proposed again.
   */
  public function testHomePageByAlias(): void {
    $this->installEntitySchema('node');
    $this->installConfig(['filter', 'node']);
    NodeType::create(['type' => 'page', 'name' => 'Basic page'])->save();
    Role::create(['id' => RoleInterface::ANONYMOUS_ID, 'label' => 'Anonymous'])->grantPermission('access content')->save();
    $this->languages('domain', ['fr' => 'gooddeal.example', 'en' => 'en.gooddeal.example']);
    foreach (['Welcome' => 1000, 'Home' => 2000] as $title => $created) {
      Node::create(['type' => 'page', 'title' => $title, 'created' => $created, 'status' => 1])->save();
    }
    PathAlias::create(['path' => '/node/2', 'alias' => '/home', 'langcode' => 'fr'])->save();
    $this->config('system.site')->set('page.front', '/home')->save();
    $this->service('language_manager', ConfigurableLanguageManagerInterface::class)
      ->getLanguageConfigOverride('en', 'system.site')
      ->set('page.front', '/node/1')
      ->save();
    $this->at = 'https://en.gooddeal.example';

    $this->page();
    $this->assertSession()->statusMessageNotExists();
    $this->connect();

    self::assertSame(['https://gooddeal.example/', 'https://gooddeal.example/node/1'], $this->deltaQa->pages);
  }

  /**
   * One site at the domains of its languages: known by the one of its default.
   */
  public function testDomainOfEachLanguage(): void {
    $this->languages('domain', ['fr' => 'gooddeal.example', 'en' => 'en.gooddeal.example']);

    foreach (['https://gooddeal.example', 'https://en.gooddeal.example'] as $address) {
      self::assertSame(['https://gooddeal.example', 'https://gooddeal.example/'], $this->asked(Request::create("$address/admin")));
    }
    self::assertSame('https://staging.gooddeal.example', $this->asked(Request::create('https://staging.gooddeal.example/admin'))[0], 'A copy is not one of them');

    $this->connected();
    $this->at = 'https://en.gooddeal.example';
    $this->assertPageSays('This site is connected to Delta-QA', 'status');
  }

  /**
   * The home page is the one of the default language, whatever the person's.
   *
   * Drupal keeps the domains typed before the site changed to prefixes.
   */
  public function testPrefixOfEachLanguage(): void {
    $this->languages('path_prefix', ['fr' => 'fr', 'en' => 'en']);
    $this->config('language.negotiation')->set('url.domains', ['fr' => 'gooddeal.test', 'en' => 'gooddeal.example'])->save();

    self::assertSame(['https://gooddeal.example', 'https://gooddeal.example/fr'], $this->asked(Request::create('https://gooddeal.example/en/admin')));
  }

  /**
   * A site in a directory of its domain is not the one of the domain.
   */
  public function testInDirectory(): void {
    $request = Request::create('https://gooddeal.example:8443/shop/admin', server: [
      'SCRIPT_NAME' => '/shop/index.php',
      'SCRIPT_FILENAME' => '/var/www/html/shop/index.php',
    ]);

    self::assertSame(['https://gooddeal.example:8443/shop', 'https://gooddeal.example:8443/shop/'], $this->asked($request));
  }

}
