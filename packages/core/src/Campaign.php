<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core;

use DeltaQa\Cms\Core\Model\Cms;

/**
 * The campaign parameters of a link a person opens at Delta-QA.
 *
 * Delta-QA reads the utm_* parameters in the address of its page, and so knows
 * that a visit, or an account, comes from the extension, and from which place
 * of it.
 *
 * Each extension is its own campaign, named after its CMS. What both share, the
 * core and the README of the repository, is the campaign SHARED. Only the
 * service of Delta-QA measures: the links of a site connected to an On-Premise
 * installation carry nothing.
 *
 * The texts of the stores, of Packagist and of the repository are written by
 * hand, with the links inStore(), inPackagist() and inReadme() give. A test of
 * the core compares them.
 */
final class Campaign {

  /**
   * The campaign of what the WordPress plugin and the Drupal module share.
   */
  public const SHARED = 'safe-updates';

  /**
   * The connection window, where Delta-QA asks for the authorization.
   */
  public const CONNECT = 'connect';

  /**
   * The link "See in Delta-QA", beside the name of the linked site.
   */
  public const SEE_SITE = 'see-site';

  /**
   * The link "Review the changes", once a check has finished.
   */
  public const SEE_VERIFICATION = 'see-verification';

  /**
   * The link "See in Delta-QA", when the check could not finish.
   */
  public const SEE_FAILED_VERIFICATION = 'see-failed-verification';

  /**
   * The notice of the admin, while a check waits for a judgement.
   */
  public const NOTICE = 'notice';

  /**
   * Constructs a new Campaign object.
   *
   * @param string|null $source
   *   Where the person comes from. NULL when nothing is measured.
   * @param string $medium
   *   The kind of place the link is in.
   * @param string $name
   *   The name of the campaign.
   */
  private function __construct(
    private readonly ?string $source,
    private readonly string $medium,
    private readonly string $name,
  ) {
  }

  /**
   * Returns the campaign of a link in the admin of a site.
   *
   * @param \DeltaQa\Cms\Core\Model\Cms $cms
   *   The CMS of the site.
   * @param string $appUrl
   *   The address of Delta-QA the extension talks to. Only the links to its own
   *   service carry the campaign.
   */
  public static function inAdmin(Cms $cms, string $appUrl): self {
    $service = strcasecmp(rtrim($appUrl, '/'), Endpoint::SAAS_URL) === 0;

    return new self($service ? self::cms($cms) : NULL, 'plugin', self::name($cms));
  }

  /**
   * Returns the campaign of the extension in the store of its CMS.
   */
  public static function inStore(Cms $cms): self {
    return new self(self::cms($cms) . '.org', 'store', self::name($cms));
  }

  /**
   * Returns the campaign of a README of the repository on GitHub.
   *
   * @param \DeltaQa\Cms\Core\Model\Cms|null $cms
   *   The extension the README is about. NULL for the README of the repository.
   */
  public static function inReadme(?Cms $cms = NULL): self {
    return new self('github', 'readme', self::name($cms));
  }

  /**
   * Returns the campaign of a package on Packagist, homepage included.
   *
   * @param \DeltaQa\Cms\Core\Model\Cms|null $cms
   *   The extension of the package. NULL for the core.
   */
  public static function inPackagist(?Cms $cms = NULL): self {
    return new self('packagist', 'composer', self::name($cms));
  }

  /**
   * Adds the parameters of the campaign to a link.
   *
   * @param string $url
   *   The link. The parameters it already carries are kept, a utm_* one
   *   included.
   * @param string $content
   *   The place of the link, a word of the address: CONNECT, NOTICE...
   *
   * @return string
   *   The link, with the parameters of the campaign.
   *
   * @throws \InvalidArgumentException
   *   When the place is not a word of an address.
   */
  public function link(string $url, string $content): string {
    if (preg_match('/^[a-z0-9][a-z0-9.-]*$/', $content) !== 1) {
      throw new \InvalidArgumentException('Not the place of a link: ' . $content);
    }
    if ($this->source === NULL) {
      return $url;
    }
    $fragmentAt = strpos($url, '#');
    $fragment = $fragmentAt === FALSE ? '' : substr($url, $fragmentAt);
    $address = $fragmentAt === FALSE ? $url : substr($url, 0, $fragmentAt);
    $queryAt = strpos($address, '?');
    parse_str($queryAt === FALSE ? '' : substr($address, $queryAt + 1), $present);
    $added = array_diff_key([
      'utm_source' => $this->source,
      'utm_medium' => $this->medium,
      'utm_campaign' => $this->name,
      'utm_content' => $content,
    ], $present);
    if ($added === []) {
      return $url;
    }
    $joint = $queryAt === FALSE ? '?' : (str_ends_with($address, '?') || str_ends_with($address, '&') ? '' : '&');

    return $address . $joint . http_build_query($added, '', '&', PHP_QUERY_RFC3986) . $fragment;
  }

  /**
   * Returns the name of the campaign of an extension, or of what both share.
   */
  private static function name(?Cms $cms): string {
    return $cms === NULL ? self::SHARED : self::cms($cms);
  }

  /**
   * Returns the word that names a CMS in an address.
   */
  private static function cms(Cms $cms): string {
    return match ($cms) {
      Cms::Wordpress => 'wordpress',
      Cms::Drupal => 'drupal',
    };
  }

}
