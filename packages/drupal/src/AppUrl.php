<?php

declare(strict_types=1);

namespace Drupal\delta_qa;

use Drupal\delta_qa\CmsCore\Campaign;
use Drupal\delta_qa\CmsCore\Endpoint;
use Drupal\delta_qa\CmsCore\Model\Cms;
use Drupal\Core\Site\Settings;

/**
 * Where Delta-QA answers.
 *
 * Its own service by default; an On-Premise installation names its address in
 * settings.php: $settings['delta_qa_app_url'] = 'https://delta-qa.example.com';
 */
final class AppUrl {

  public const SETTING = 'delta_qa_app_url';

  /**
   * The address of the screens of Delta-QA.
   *
   * @throws \InvalidArgumentException
   *   When the setting is defined but is not an address.
   */
  public static function get(): string {
    $url = Settings::get(self::SETTING, Endpoint::SAAS_URL);
    if (!is_string($url) || $url === '') {
      throw new \InvalidArgumentException('$settings[\'' . self::SETTING . '\'] is defined but is not an address');
    }
    return $url;
  }

  /**
   * The endpoint of the CMS API and of the authorization server.
   */
  public static function endpoint(): Endpoint {
    return Endpoint::forApp(self::get());
  }

  /**
   * The campaign of the links a person opens at Delta-QA.
   */
  public static function campaign(): Campaign {
    return Campaign::inAdmin(Cms::Drupal, self::get());
  }

  /**
   * The list of the sites in Delta-QA.
   */
  public static function sites(): string {
    return rtrim(self::get(), '/') . '/sites';
  }

}
