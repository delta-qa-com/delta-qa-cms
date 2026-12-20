<?php

declare(strict_types=1);

namespace Drupal\delta_qa;

/**
 * Whether the admin of this site can receive the return of the window.
 *
 * Delta-QA sends the browser back only to an https address, or to http on this
 * very computer (localhost, 127.0.0.1, [::1]) for a site under development. A
 * site in plain http is refused before the window opens, with a message that
 * says so: the window would end on a refusal. This class holds the whole
 * decision: to accept another address, change accepts() only.
 */
final class ReturnAddressPolicy {

  private const LOOPBACK_HOSTS = ['localhost', '127.0.0.1', '[::1]', '::1'];

  /**
   * Whether Delta-QA sends the browser back to this address.
   */
  public static function accepts(string $returnAddress): bool {
    $scheme = strtolower((string) parse_url($returnAddress, PHP_URL_SCHEME));
    $host = strtolower((string) parse_url($returnAddress, PHP_URL_HOST));
    if ($host === '') {
      return FALSE;
    }
    return $scheme === 'https' || ($scheme === 'http' && in_array($host, self::LOOPBACK_HOSTS, TRUE));
  }

}
