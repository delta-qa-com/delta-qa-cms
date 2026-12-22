<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Model;

/**
 * The latest screenshot of a page, in small.
 *
 * It is the JPEG image as Delta-QA sent it.
 */
final class Photo {

  public const TYPE = 'image/jpeg';

  public function __construct(
    public readonly string $bytes,
  ) {
  }

}
