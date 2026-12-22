<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Updates;

/**
 * The software of the site, read from its files.
 *
 * An update is so seen whatever made it: the admin, a command line, or an
 * archive sent over the old files.
 */
interface SoftwareInventoryInterface {

  /**
   * Returns the software of the site.
   *
   * @return list<\DeltaQa\Cms\Core\Updates\Software>
   *   The CMS, its extensions and its theme.
   */
  public function installed(): array;

}
