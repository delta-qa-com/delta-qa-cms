<?php

declare(strict_types=1);

namespace Drupal\delta_qa;

use Drupal\Core\Site\Settings;
use Drupal\delta_qa\CmsCore\Campaign;
use Drupal\delta_qa\CmsCore\Endpoint;
use Drupal\delta_qa\CmsCore\Model\Cms;

/**
 * Where Delta-QA answers.
 *
 * Its own service by default; an On-Premise installation names its address in
 * settings.php: $settings['delta_qa_app_url'] = 'https://delta-qa.example.com';
 */
final class AppUrl {

  private const SETTING = 'delta_qa_app_url';

  /**
   * The API of Delta-QA and its authorization server.
   *
   * @return \Drupal\delta_qa\CmsCore\Endpoint|null
   *   NULL when the address written in settings.php is not a web address.
   */
  public static function endpoint(): ?Endpoint {
    try {
      return Endpoint::forApp(self::get());
    }
    catch (\InvalidArgumentException) {
      return NULL;
    }
  }

  /**
   * The list of the sites in Delta-QA.
   */
  public static function sites(): string {
    return rtrim(self::get(), '/') . '/sites';
  }

  /**
   * A link a person opens at Delta-QA, with the campaign of the module.
   *
   * @param string $url
   *   The address, at Delta-QA.
   * @param string $place
   *   The place of the link in the admin: a constant of Campaign.
   */
  public static function link(string $url, string $place): string {
    return Campaign::inAdmin(Cms::Drupal, self::get())->link($url, $place);
  }

  /**
   * The address of the screens of Delta-QA, as settings.php names it.
   */
  private static function get(): string {
    $url = Settings::get(self::SETTING, Endpoint::SAAS_URL);
    return is_string($url) ? $url : '';
  }

}
