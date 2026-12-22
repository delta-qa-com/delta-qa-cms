<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Link;

/**
 * Tells a site from its copies.
 *
 * A copy never uses nor withdraws the connection of the original. The address
 * the site was linked at is kept as a fingerprint: the tools that copy a site
 * rewrite its address wherever they find it in the database.
 *
 * A change of scheme, or of a leading "www.", is still the same site.
 */
final class SiteAddress {

  /**
   * Returns the fingerprint of an address.
   *
   * @param string $address
   *   The address.
   *
   * @return string|null
   *   Its fingerprint. NULL when the address names no host: nothing can be told
   *   from it.
   */
  public static function fingerprint(string $address): ?string {
    $parts = parse_url($address);
    $host = is_array($parts) ? ($parts['host'] ?? '') : '';
    if (!is_array($parts) || $host === '') {
      return NULL;
    }
    $host = strtolower($host);
    if (str_starts_with($host, 'www.')) {
      $host = substr($host, 4);
    }

    return hash('sha256', $host . ':' . ($parts['port'] ?? '') . rtrim($parts['path'] ?? '', '/'));
  }

}
