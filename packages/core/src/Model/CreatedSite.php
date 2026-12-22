<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Model;

/**
 * The site Delta-QA linked: its identifier, named in every later call.
 */
final class CreatedSite {

  /**
   * Constructs a new CreatedSite object.
   *
   * @param string $id
   *   The site at Delta-QA.
   * @param bool $created
   *   TRUE when the site was created. FALSE when the workspace already held a
   *   site at this address, as after an extension is installed again: its boxes
   *   and pages are kept.
   */
  public function __construct(public readonly string $id, public readonly bool $created) {
  }

}
