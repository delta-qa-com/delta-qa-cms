<?php

declare(strict_types=1);

namespace Drupal\Tests\delta_qa\Kernel;

use Behat\Mink\Driver\BrowserKitDriver;
use Drupal\Core\CronInterface;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\DrupalKernelInterface;
use Drupal\Core\Extension\ExtensionPathResolver;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Extension\ModuleInstallerInterface;
use Drupal\Core\Extension\Requirement\RequirementSeverity;
use Drupal\Core\KeyValueStore\KeyValueFactoryInterface;
use Drupal\Core\Lock\DatabaseLockBackend;
use Drupal\Core\Routing\RedirectDestinationInterface;
use Drupal\Core\Routing\RequestContext;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\State\StateInterface;
use Drupal\Core\Update\UpdateHookRegistry;
use Drupal\Core\Update\UpdateRegistry;
use Drupal\KernelTests\KernelTestBase;
use Drupal\system\SystemManager;
use Drupal\Tests\delta_qa\CmsCore\DeltaQaInMemory;
use Drupal\Tests\delta_qa\CmsCore\DeltaQaTransport;
use Drupal\Tests\delta_qa\CmsCore\FixedClock;
use Drupal\Tests\delta_qa\Support\PersonSession;
use Drupal\Tests\delta_qa\Support\SiteFiles;
use Drupal\Tests\delta_qa\Support\SiteLog;
use Drupal\Tests\HttpKernelUiHelperTrait;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/**
 * GoodDeal, a site made with Drupal, that talks to a Delta-QA in memory.
 *
 * A person opens the pages of its admin; cron runs at its address. Nothing of
 * the module is replaced: only the way to Delta-QA, the clock, and the
 * directory where it reads the versions of the site.
 */
abstract class DeltaQaKernelTestBase extends KernelTestBase {

  use HttpKernelUiHelperTrait;
  use UserCreationTrait;

  protected const SITE = 'https://gooddeal.example';

  /**
   * The page of the module.
   */
  protected const PAGE = '/admin/config/services/delta-qa';

  protected const APP = DeltaQaInMemory::APP;

  protected const CAMPAIGN = 'utm_source=drupal&utm_medium=plugin&utm_campaign=drupal&utm_content=';

  /**
   * How long Drupal takes the last run of cron for recent, in seconds.
   */
  protected const RECENTLY = 172800;

  /**
   * What an administrator of GoodDeal may do.
   */
  protected const ADMINISTRATOR = [
    'administer site configuration',
    'access administration pages',
    'administer modules',
  ];

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'path_alias', 'delta_qa', 'delta_qa_test_token'];

  /**
   * {@inheritdoc}
   */
  protected bool $usesSuperUserAccessPolicy = FALSE;

  /**
   * The address the person opens, and cron runs at.
   */
  protected string $at = self::SITE;

  /**
   * The time it is.
   */
  protected FixedClock $clock;

  /**
   * Delta-QA.
   */
  protected DeltaQaInMemory $deltaQa;

  /**
   * The files an update replaces.
   */
  protected SiteFiles $files;

  /**
   * What the module wrote in the log of the site.
   *
   * @var \ArrayObject<int, string>
   */
  protected \ArrayObject $log;

  /**
   * The person signed in.
   */
  private AccountInterface $person;

  /**
   * The session of the person.
   */
  protected Session $session;

  /**
   * {@inheritdoc}
   */
  public function register(ContainerBuilder $container): void {
    parent::register($container);
    // As on a site: a kernel test of Drupal 10 does not read it from there.
    $container->getDefinition('datetime.time')->setArguments([new Reference('request_stack')]);
    // As on a site too: the others see that cron is running.
    $container->register('lock', DatabaseLockBackend::class)->addArgument(new Reference('database'));
    if (!$container->hasDefinition('delta_qa.extension')) {
      // The module has just been uninstalled.
      return;
    }
    $this->clock ??= new FixedClock(new \DateTimeImmutable('2026-12-18T10:00:00Z'));
    $this->deltaQa ??= new DeltaQaInMemory($this->clock->now(...));
    $this->log ??= new \ArrayObject();
    $this->session ??= new Session(new MockArraySessionStorage());
    $root = $this->siteDirectory . '/root';
    $this->files ??= new SiteFiles($root);

    // Synthetic, so that installing a module does not bring back the network.
    foreach (['delta_qa.clock' => $this->clock, 'delta_qa.transport' => new DeltaQaTransport($this->deltaQa)] as $id => $service) {
      $container->getDefinition($id)->setSynthetic(TRUE);
      $container->set($id, $service);
    }
    $container->getDefinition('delta_qa.drupal_version')->replaceArgument(0, $root);
    $container->getDefinition('delta_qa.software')->replaceArgument(6, $root);
    $container->register('delta_qa_test.log', SiteLog::class)->addArgument($this->log)->addTag('logger');
    $container->register('delta_qa_test.session', PersonSession::class)->addArgument($this->session)->addTag('event_subscriber');
  }

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('path_alias');
    $this->installSchema('user', ['users_data']);
    $this->installConfig(['system']);
    $this->config('system.site')->set('name', 'GoodDeal')->save();
    $this->config('system.date')->set('timezone.default', 'Europe/Paris')->save();
    $this->drupalState()->set('install_time', $this->clock->now()->getTimestamp());
    $this->databaseIsUpToDate();
    $this->files->drupal("<?php\n\nclass Drupal {\n\n  const VERSION = '" . \Drupal::VERSION . "';\n\n}\n");
    $this->updated('delta_qa_test_token', '8.x-1.17');
    $this->signsIn(self::ADMINISTRATOR);
  }

  /**
   * A person signs in.
   *
   * @param list<string> $permissions
   *   What this person may do.
   *
   * @return \Drupal\Core\Session\AccountInterface
   *   Who signed in.
   */
  protected function signsIn(array $permissions): AccountInterface {
    $this->person = $this->createUser($permissions);
    $this->setCurrentUser($this->person);
    return $this->person;
  }

  /**
   * The database updates of every module have run, as once it is installed.
   *
   * Those Drupal has removed since too: a site without them is too old for it.
   */
  protected function databaseIsUpToDate(): void {
    $modules = $this->service('module_handler', ModuleHandlerInterface::class);
    $updates = $this->service('update.update_hook_registry', UpdateHookRegistry::class);
    $names = array_keys($modules->getModuleList());
    // All of them first: Drupal lists the updates of every module at once.
    foreach ($names as $module) {
      $modules->loadInclude($module, 'install');
    }
    $postUpdates = $this->service('update.post_update_registry', UpdateRegistry::class);
    $done = $postUpdates->getPendingUpdateFunctions();
    foreach ($names as $module) {
      $hook = $module . '_update_last_removed';
      $removed = function_exists($hook) ? $hook() : NULL;
      $updates->setInstalledVersion($module, max([
        \Drupal::CORE_MINIMUM_SCHEMA_VERSION,
        is_int($removed) ? $removed : 0,
        ...$updates->getAvailableUpdates($module),
      ]));
      array_push($done, ...array_keys($postUpdates->getRemovedPostUpdates($module)));
    }
    $postUpdates->registerInvokedUpdates(array_filter($done, is_string(...)));
  }

  /**
   * A person installs, or uninstalls, modules in the admin.
   *
   * The site has another container then: its next pages come from that one.
   *
   * @param \Closure(\Drupal\Core\Extension\ModuleInstallerInterface): bool $what
   *   What the person does.
   */
  protected function modules(\Closure $what): void {
    $request = Request::create($this->at . '/admin/modules', 'POST');
    self::assertTrue($this->answers($request, fn (): bool => $what($this->service('module_installer', ModuleInstallerInterface::class))));
    $this->container = \Drupal::getContainer();
    $this->mink = NULL;
    $this->databaseIsUpToDate();
  }

  /**
   * The files of a module, or of a theme, now say this: an update ended.
   *
   * @param string $name
   *   Its machine name.
   * @param string|float|null $version
   *   Its version, a number when it is written without quotes; NULL when they
   *   say none.
   * @param array<string, string> $info
   *   What they say more.
   * @param 'module'|'theme' $type
   *   What it is.
   */
  protected function updated(string $name, string|float|null $version, array $info = [], string $type = 'module'): void {
    $this->files->extension(
      $this->fileOf($name, $type),
      $info + ['name' => 'Token', 'type' => $type] + ($version === NULL ? [] : ['version' => $version]),
    );
  }

  /**
   * The info file of a module or a theme, from the root of the site.
   *
   * @param string $name
   *   Its machine name.
   * @param 'module'|'theme' $type
   *   What it is.
   */
  protected function fileOf(string $name, string $type = 'module'): string {
    $file = $this->service('extension.path.resolver', ExtensionPathResolver::class)->getPathname($type, $name);
    self::assertNotNull($file);
    return $file;
  }

  /**
   * Opens a page of the site.
   *
   * @param string $path
   *   Its address, whole when each language has its domain.
   *
   * @return string
   *   Its HTML.
   */
  protected function visit(string $path): string {
    // A kernel test never ends a request: the page would not be the main one.
    $requests = $this->service('request_stack', RequestStack::class);
    while ($requests->getCurrentRequest() !== NULL) {
      $requests->pop();
    }
    // Nor does it forget where the first page was to come back to.
    $this->service('redirect.destination', RedirectDestinationInterface::class)->set($path);
    $this->getSession()->visit(str_starts_with($path, '/') ? $this->at . $path : $path);
    return $this->getSession()->getPage()->getContent();
  }

  /**
   * Opens the page of the module.
   *
   * @return string
   *   Its HTML.
   */
  protected function page(): string {
    return $this->visit(self::PAGE);
  }

  /**
   * Checks what the page of the module says, read again.
   *
   * @param string $sentence
   *   The sentence, as the person reads it.
   * @param 'status'|'warning'|'error' $type
   *   The type of message that says it.
   */
  protected function assertPageSays(string $sentence, string $type): void {
    $this->page();
    $this->assertSession()->statusMessageContains($sentence, $type);
  }

  /**
   * An attribute of an element of the page.
   *
   * @param string $marker
   *   The attribute that marks the element.
   * @param string|null $attribute
   *   The attribute to read; the marker itself when NULL.
   */
  protected function attributeOf(string $marker, ?string $attribute = NULL): string {
    $element = $this->getSession()->getPage()->find('css', '[' . $marker . ']');
    self::assertNotNull($element, 'The page has no ' . $marker);
    return (string) $element->getAttribute($attribute ?? $marker);
  }

  /**
   * The state of the site, as the script of the page reads it.
   *
   * @return array<array-key, mixed>
   *   What it receives.
   *
   * @phpstan-impure
   */
  protected function stateOfTheSite(): array {
    $this->page();
    $this->visit($this->attributeOf('data-delta-qa-status'));
    $this->assertSession()->statusCodeEquals(200);
    $answer = json_decode($this->getSession()->getPage()->getContent(), TRUE, 8, JSON_THROW_ON_ERROR);
    self::assertIsArray($answer);
    return $answer;
  }

  /**
   * The person chooses "Connect to Delta-QA".
   *
   * @return string
   *   The address the window opens at Delta-QA.
   */
  protected function window(): string {
    $this->page();
    return $this->sentTo($this->attributeOf('data-delta-qa-connect', 'href'));
  }

  /**
   * Opens an address of the site that sends to another.
   *
   * @return string
   *   Where it sends; empty when it does not.
   */
  protected function sentTo(string $path): string {
    $driver = $this->getSession()->getDriver();
    self::assertInstanceOf(BrowserKitDriver::class, $driver);
    $driver->getClient()->followRedirects(FALSE);
    $this->visit($path);
    $driver->getClient()->followRedirects(TRUE);
    return (string) $this->getSession()->getResponseHeader('Location');
  }

  /**
   * The window comes back to the site.
   *
   * @param array<string, string> $query
   *   What Delta-QA answers with.
   *
   * @return string
   *   The page it shows.
   */
  protected function comesBack(array $query): string {
    return $this->visit(self::PAGE . '/return?' . http_build_query($query));
  }

  /**
   * The person connects the site, in the window.
   *
   * @return string
   *   The page the window comes back to.
   */
  protected function connect(): string {
    return $this->comesBack($this->deltaQa->agrees($this->window()));
  }

  /**
   * The site is connected, its first check over, with nothing to review.
   *
   * The calls that led there are forgotten.
   */
  protected function connected(): void {
    $this->connect();
    $this->deltaQa->checkFinishes();
    self::assertSame('nothing_to_review', $this->stateOfTheSite()['state']);
    $this->deltaQa->calls = [];
  }

  /**
   * The line of the module in the status report.
   *
   * @return array{string, int, string}
   *   Its value, how serious it is — as Drupal numbers it — and what it says.
   */
  protected function statusReport(): array {
    // Asked from a page, as a person opens it.
    $this->visit(self::PAGE);
    $lines = $this->service('system.manager', SystemManager::class)->listRequirements();
    $line = $lines['delta_qa'] ?? NULL;
    self::assertIsArray($line);
    $severity = $line['severity'] ?? NULL;
    $value = $line['value'] ?? NULL;
    $description = $line['description'] ?? '';
    self::assertInstanceOf(\Stringable::class, $value);
    self::assertSame(enum_exists(RequirementSeverity::class), $severity instanceof RequirementSeverity, 'As this Drupal wants it');
    return [
      (string) $value,
      $severity instanceof \BackedEnum ? (int) $severity->value : (is_int($severity) ? $severity : -2),
      $description instanceof \Stringable ? html_entity_decode(strip_tags((string) $description), ENT_QUOTES) : '',
    ];
  }

  /**
   * Cron runs, called at the address of the site or at another.
   */
  protected function cron(?string $at = NULL): void {
    $this->answers(Request::create(($at ?? $this->at) . '/'), function (): void {
      self::assertTrue($this->service('cron', CronInterface::class)->run());
    });
    // Drupal notes when it ran by the clock of the computer.
    $this->drupalState()->set('system.cron_last', $this->clock->now()->getTimestamp());
  }

  /**
   * What comes next is served by another process, that reads these settings.
   *
   * @param array<string, string> $settings
   *   What it reads otherwise in settings.php.
   */
  protected function anotherProcess(array $settings): void {
    foreach ($settings as $name => $value) {
      $this->setSetting($name, $value);
    }
    $this->service('kernel', DrupalKernelInterface::class)->rebuildContainer();
    $this->container = \Drupal::getContainer();
    $this->mink = NULL;
  }

  /**
   * What another process does for the person while this one waits.
   *
   * This one goes on with the request it serves, in the name of whom it does,
   * and with what it had read of the state of Drupal.
   *
   * @param \Closure(): mixed $does
   *   What the other does.
   */
  protected function meanwhile(\Closure $does): void {
    $requests = $this->service('request_stack', RequestStack::class);
    $served = [];
    while (($request = $requests->pop()) !== NULL) {
      array_unshift($served, $request);
    }
    $account = $this->service('current_user', AccountProxyInterface::class)->getAccount();
    $this->setCurrentUser($this->person);
    $before = $this->kept();
    $does();
    $after = $this->kept();
    $this->setCurrentUser($account);
    $this->drupalState()->deleteMultiple(array_keys($after));
    $this->drupalState()->setMultiple($before);
    $stored = $this->service('keyvalue', KeyValueFactoryInterface::class)->get('state');
    $stored->deleteMultiple(array_keys($before));
    $stored->setMultiple($after);
    foreach ($served as $request) {
      $requests->push($request);
      $this->service('router.request_context', RequestContext::class)->fromRequest($request);
    }
  }

  /**
   * The site answers a request that no page of it does.
   *
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   What the site is asked.
   * @param \Closure(): T $what
   *   What it does meanwhile.
   *
   * @return T
   *   What comes out of it.
   *
   * @template T
   */
  protected function answers(Request $request, \Closure $what): mixed {
    $request->setSession($this->session);
    $requests = $this->service('request_stack', RequestStack::class);
    $requests->push($request);
    $this->service('router.request_context', RequestContext::class)->fromRequest($request);
    $done = $what();
    $requests->pop();
    return $done;
  }

  /**
   * What the module keeps in the state of Drupal.
   *
   * @return array<string, mixed>
   *   Each value, by its key.
   */
  protected function kept(): array {
    $kept = [];
    foreach ($this->service('keyvalue', KeyValueFactoryInterface::class)->get('state')->getAll() as $key => $value) {
      if (str_starts_with((string) $key, 'delta_qa.')) {
        $kept[(string) $key] = $value;
      }
    }
    ksort($kept);
    return $kept;
  }

  /**
   * The state of Drupal.
   */
  protected function drupalState(): StateInterface {
    return $this->service('state', StateInterface::class);
  }

  /**
   * A service, of its class.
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
    // The one the site has now: installing a module makes another container.
    $service = \Drupal::getContainer()->get($id);
    self::assertInstanceOf($class, $service);
    return $service;
  }

}
