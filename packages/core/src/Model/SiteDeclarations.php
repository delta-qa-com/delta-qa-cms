<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Model;

/**
 * What the CMS says of its site.
 *
 * It is its name, its CMS with its version, its language and its time zone.
 * Delta-QA visits the pages in that language and time zone. A name or a version
 * longer than Delta-QA keeps is sent cut.
 */
final class SiteDeclarations {

  /**
   * The longest name Delta-QA keeps.
   */
  public const MAX_NAME = 200;

  /**
   * The longest version of a CMS Delta-QA keeps.
   */
  public const MAX_CMS_VERSION = 50;

  /**
   * Constructs a new SiteDeclarations object.
   *
   * @param string $name
   *   The name of the site.
   * @param \DeltaQa\Cms\Core\Model\Cms $cms
   *   Its CMS.
   * @param string $cmsVersion
   *   The version of its CMS.
   * @param string $language
   *   Its language, as the CMS gives it, in BCP 47: fr-FR.
   * @param string $timezone
   *   Its time zone, as the CMS gives it, of the IANA: Europe/Paris.
   */
  public function __construct(
    public readonly string $name,
    public readonly Cms $cms,
    public readonly string $cmsVersion,
    public readonly string $language,
    public readonly string $timezone,
  ) {
  }

  /**
   * Returns what Delta-QA receives.
   *
   * @return array{name: string, cms: string, cmsVersion: string, language: string, timezone: string}
   *   The declarations, by name.
   */
  public function toJson(): array {
    return [
      'name' => Text::atMost($this->name, self::MAX_NAME),
      'cms' => $this->cms->value,
      'cmsVersion' => Text::atMost($this->cmsVersion, self::MAX_CMS_VERSION),
      'language' => $this->language,
      'timezone' => $this->timezone,
    ];
  }

}
