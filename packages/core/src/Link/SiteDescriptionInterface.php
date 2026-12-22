<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Link;

use DeltaQa\Cms\Core\Model\SiteDeclarations;

/**
 * What the CMS says of its site when it is linked, and when it changes.
 */
interface SiteDescriptionInterface {

  /**
   * Returns the address this copy of the site answers at now.
   *
   * It tells the site from its copies.
   *
   * @return string|null
   *   The address. NULL when this process cannot say it, as on a command line.
   */
  public function address(): ?string;

  /**
   * Returns the address of the site as visitors open it.
   *
   * It is the one Delta-QA holds.
   */
  public function url(): string;

  /**
   * Returns what the site says of itself.
   *
   * @throws \DeltaQa\Cms\Core\Exception\DeltaQaException
   *   When the CMS cannot say one of them.
   */
  public function declarations(): SiteDeclarations;

  /**
   * Returns the pages proposed to a site without any.
   *
   * @return list<\DeltaQa\Cms\Core\Model\PageRequest>
   *   One page of each type the site publishes, the main ones first.
   *
   * @throws \DeltaQa\Cms\Core\Exception\DeltaQaException
   *   When the CMS cannot say them.
   */
  public function pages(): array;

}
