<?php

declare(strict_types=1);

namespace Drupal\delta_qa;

use Drupal\delta_qa\CmsCore\Model\Cms;
use Drupal\delta_qa\CmsCore\Model\SiteDeclarations;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Url;
use Drupal\delta_qa\Exception\TimezoneNotSetException;

/**
 * What Drupal says of this site.
 *
 * Its address, and what the module declares to Delta-QA: its name, its
 * version, its language, its time zone.
 */
final class DrupalSite {

  public function __construct(
    private readonly ConfigFactoryInterface $config,
    private readonly LanguageManagerInterface $languages,
  ) {
  }

  /**
   * The address of the site, as visitors open it in its default language.
   */
  public function url(): string {
    return Url::fromRoute('<front>', [], ['absolute' => TRUE, 'language' => $this->languages->getDefaultLanguage()])->toString();
  }

  /**
   * What the module declares to Delta-QA.
   *
   * @throws \Drupal\delta_qa\Exception\TimezoneNotSetException
   *   When the site has no default time zone.
   */
  public function declarations(): SiteDeclarations {
    $name = $this->config->get('system.site')->get('name');
    $name = is_string($name) ? trim(strip_tags($name)) : '';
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
   * The IANA time zone of the site: Drupal only offers named zones.
   *
   * @throws \Drupal\delta_qa\Exception\TimezoneNotSetException
   *   When the site has none.
   */
  public function timezone(): string {
    $zone = $this->config->get('system.date')->get('timezone.default');
    if (!is_string($zone) || $zone === '') {
      throw new TimezoneNotSetException('The site has no default time zone: choose one in Regional settings');
    }
    return $zone;
  }

}
