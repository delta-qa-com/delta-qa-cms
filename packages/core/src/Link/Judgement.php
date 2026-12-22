<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Link;

use DeltaQa\Cms\Core\Model\Site;

/**
 * The last check of a site, while it waits for a person's judgement.
 *
 * It is what every page of the admin says.
 *
 * Delta-QA compares the pages with those last approved. As long as no one
 * judges a check, the next one also shows what the updates before it changed:
 * they are all named, never the latest alone.
 */
final class Judgement {

  /**
   * The most updates named: a sentence does not name dozens of them.
   */
  private const NAMED = 5;

  /**
   * The first software updated since the last judgement, with its version.
   *
   * Each is named as "WooCommerce 9.5".
   *
   * @var list<string>
   */
  public readonly array $names;

  /**
   * Constructs a new Judgement object.
   *
   * @param int $pages
   *   The pages that changed, one at least.
   * @param array<array-key, string> $versions
   *   The version of each software named, by the name of this software.
   * @param bool $more
   *   Whether other software was updated too.
   * @param string $url
   *   Where a person judges the check, at Delta-QA.
   */
  private function __construct(
    public readonly int $pages,
    private readonly array $versions,
    public readonly bool $more,
    public readonly string $url,
  ) {
    $names = [];
    foreach ($versions as $name => $version) {
      $names[] = trim($name . ' ' . $version);
    }
    $this->names = $names;
  }

  /**
   * Returns the last check of a site, while it waits for a judgement.
   *
   * @param \DeltaQa\Cms\Core\Model\Site $site
   *   The site, as it has just been read.
   * @param self|null $before
   *   The check that waited when the site was read last. NULL when none did.
   *
   * @return self|null
   *   The check. NULL when nothing waits for a judgement.
   */
  public static function of(Site $site, ?self $before): ?self {
    $last = $site->lastVerification;
    if ($last === NULL || !$last->isPending()) {
      return NULL;
    }
    $versions = $before->versions ?? [];
    $more = $before->more ?? FALSE;
    foreach ($last->launches as $launch) {
      foreach (self::updated($launch) as $name => $version) {
        if (isset($versions[$name]) || count($versions) < self::NAMED) {
          $versions[$name] = $version;
        }
        else {
          $more = TRUE;
        }
      }
    }

    return new self($last->pendingPages, $versions, $more, $last->url);
  }

  /**
   * Returns what the CMS keeps of the check.
   *
   * @return array{pages: int, versions: array<array-key, string>, more: bool, url: string}
   *   The check, for fromArray() to read back.
   */
  public function toArray(): array {
    return ['pages' => $this->pages, 'versions' => $this->versions, 'more' => $this->more, 'url' => $this->url];
  }

  /**
   * Reads back what the CMS kept.
   *
   * @param array<array-key, mixed> $kept
   *   What toArray() gave.
   *
   * @return self|null
   *   The check. NULL when this version of the core did not keep it.
   */
  public static function fromArray(array $kept): ?self {
    $pages = $kept['pages'] ?? NULL;
    $versions = $kept['versions'] ?? NULL;
    $url = $kept['url'] ?? NULL;

    return is_int($pages) && is_array($versions) && is_string($url)
      ? new self($pages, array_filter($versions, is_string(...)), ($kept['more'] ?? NULL) === TRUE, $url)
      : NULL;
  }

  /**
   * Reads the versions the updates of a check brought.
   *
   * @param string $launch
   *   The updates, as "WooCommerce 9.4 → 9.5, Yoast SEO 24.0 → 24.1": a name
   *   may hold a comma, and a version a space.
   *
   * @return array<array-key, string>
   *   The version each update brought, by the name of the software. Words that
   *   name no update are given back as they are.
   */
  private static function updated(string $launch): array {
    $found = preg_match_all('/(.+?) \S+ → (.+?)(?:, |$)/u', $launch, $updates, PREG_SET_ORDER);
    if ($found === FALSE) {
      throw new \UnexpectedValueException('The updates of the last check could not be read: ' . preg_last_error_msg());
    }

    return $found === 0 ? [$launch => ''] : array_column($updates, 2, 1);
  }

}
