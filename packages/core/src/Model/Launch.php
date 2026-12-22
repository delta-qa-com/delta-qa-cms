<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Model;

use DeltaQa\Cms\Core\Json\JsonObject;

/**
 * A check of the site is launched: it will run, or is running.
 */
final class Launch {

  public function __construct(public readonly string $id) {
  }

  /**
   * Reads what Delta-QA answered.
   *
   * @internal
   */
  public static function fromJson(JsonObject $json): self {
    return new self($json->string('id'));
  }

}
