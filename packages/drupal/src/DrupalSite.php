<?php

declare(strict_types=1);

namespace Drupal\delta_qa;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Path\PathValidatorInterface;
use Drupal\Core\Session\AnonymousUserSession;
use Drupal\Core\Url;
use Drupal\delta_qa\CmsCore\Link\SiteDescriptionInterface;
use Drupal\delta_qa\CmsCore\Model\Cms;
use Drupal\delta_qa\CmsCore\Model\SiteDeclarations;
use Drupal\delta_qa\Exception\TimezoneNotSetException;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * What Drupal says of this site.
 *
 * Its address, its pages, and what the module declares to Delta-QA: its name,
 * its version, its language, its time zone.
 */
final class DrupalSite implements SiteDescriptionInterface {

  /**
   * The address of a process that serves no request: none a site is linked at.
   */
  private const NO_REQUEST = 'http://default';

  public function __construct(
    private readonly BasicSiteSettings $settings,
    private readonly ConfigFactoryInterface $config,
    private readonly LanguageManagerInterface $languages,
    private readonly RequestStack $requests,
    private readonly SitePages $pages,
    private readonly PathValidatorInterface $paths,
  ) {
  }

  /**
   * {@inheritdoc}
   *
   * The address of the request, whoever makes it: a person, cron, or Drush
   * with its --uri. Drupal keeps no address of its own: a copy of the site is
   * told by the address it answers at, and a command that names none acts for
   * no site.
   */
  public function address(): string {
    $request = $this->requests->getCurrentRequest();
    if ($request === NULL) {
      return self::NO_REQUEST;
    }
    $address = $request->getSchemeAndHttpHost();
    $domain = $this->domainOfTheSite($request->getHost());
    if ($domain !== NULL) {
      $address = str_replace('//' . $request->getHost(), '//' . $domain, $address);
    }
    return $address . $request->getBasePath();
  }

  /**
   * {@inheritdoc}
   *
   * As visitors open the site in its default language.
   */
  public function url(): string {
    return Url::fromRoute('<front>', [], ['absolute' => TRUE, 'language' => $this->languages->getDefaultLanguage()])
      ->toString(TRUE)
      ->getGeneratedUrl();
  }

  /**
   * Whether visitors can open the home page: Delta-QA opens it as they do.
   */
  public function homeIsOpen(): bool {
    $home = $this->settings->pathOf('page.front');
    $page = $home === '' ? FALSE : $this->paths->getUrlIfValidWithoutAccessCheck($home);
    return $page !== FALSE && $page->access(new AnonymousUserSession());
  }

  /**
   * {@inheritdoc}
   *
   * @throws \Drupal\delta_qa\Exception\TimezoneNotSetException
   *   When the site has no default time zone.
   */
  public function declarations(): SiteDeclarations {
    $name = $this->settings->name();
    return new SiteDeclarations(
      // A site may have no name: the screens of Delta-QA then name it by its
      // address.
      $name === '' ? (string) parse_url($this->url(), PHP_URL_HOST) : $name,
      Cms::Drupal,
      \Drupal::VERSION,
      $this->languages->getDefaultLanguage()->getId(),
      $this->timezone(),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function pages(): array {
    return $this->pages->proposed($this->url());
  }

  /**
   * The domain of the default language, when the host is one of another.
   *
   * A site that gives each language its domain is one site, at all of them.
   */
  private function domainOfTheSite(string $host): ?string {
    $negotiation = $this->config->get('language.negotiation')->get('url');
    if (!is_array($negotiation) || ($negotiation['source'] ?? NULL) !== 'domain' || !is_array($negotiation['domains'] ?? NULL)) {
      return NULL;
    }
    $domain = $negotiation['domains'][$this->languages->getDefaultLanguage()->getId()] ?? NULL;
    return is_string($domain) && $domain !== '' && in_array($host, $negotiation['domains'], TRUE) ? $domain : NULL;
  }

  /**
   * The IANA time zone of the site: Drupal only offers named zones.
   */
  private function timezone(): string {
    $zone = $this->config->get('system.date')->get('timezone.default');
    if (!is_string($zone) || $zone === '') {
      throw new TimezoneNotSetException('The site has no default time zone: choose one in Regional settings');
    }
    return $zone;
  }

}
