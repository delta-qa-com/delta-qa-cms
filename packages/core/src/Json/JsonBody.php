<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Json;

/**
 * The JSON body of a request.
 *
 * A CMS may give a text that is not UTF-8, as the header of an old plugin
 * written in Latin-1: its unreadable bytes are sent as U+FFFD, and the rest of
 * the call as it is.
 *
 * @internal
 */
final class JsonBody {

  /**
   * Writes values as JSON.
   *
   * @param array<array-key, mixed> $values
   *   The values to send.
   *
   * @return string
   *   The body of the request.
   */
  public static function of(#[\SensitiveParameter] array $values): string {
    return json_encode($values, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
  }

}
