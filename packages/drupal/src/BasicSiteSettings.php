<?php

declare(strict_types=1);

namespace Drupal\delta_qa;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\path_alias\AliasManagerInterface;

/**
 * The basic settings of the site, as its default language has them.
 *
 * Whoever asks: a person whose admin is in another language, or cron.
 */
final class BasicSiteSettings {

  public function __construct(
    private readonly ConfigFactoryInterface $config,
    private readonly LanguageManagerInterface $languages,
    private readonly AliasManagerInterface $aliases,
  ) {
  }

  /**
   * The name of the site, as a text.
   */
  public function name(): string {
    return trim(strip_tags($this->read('name')));
  }

  /**
   * The path of a page the settings name.
   *
   * @param string $page
   *   The setting that names it: 'page.front', 'page.403' or 'page.404'.
   *
   * @return string
   *   The path Drupal knows the page by, never its alias; empty when the
   *   settings name none.
   */
  public function pathOf(string $page): string {
    return $this->aliases->getPathByAlias($this->read($page), $this->languages->getDefaultLanguage()->getId());
  }

  /**
   * Reads a setting in the default language of the site.
   */
  private function read(string $setting): string {
    $current = $this->languages->getConfigOverrideLanguage();
    $this->languages->setConfigOverrideLanguage($this->languages->getDefaultLanguage());
    try {
      $value = $this->config->get('system.site')->get($setting);
      return is_string($value) ? $value : '';
    }
    finally {
      $this->languages->setConfigOverrideLanguage($current);
    }
  }

}
