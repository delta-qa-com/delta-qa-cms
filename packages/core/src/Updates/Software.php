<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Updates;

use DeltaQa\Cms\Core\Model\UpdateKind;

/**
 * A piece of software of the site, as its files say it now.
 *
 * It is the CMS, an extension or the theme.
 */
final class Software {

  /**
   * The name of the software for a person: its key when it has none.
   */
  public readonly string $name;

  /**
   * Its version. NULL when its files say none now.
   */
  public readonly ?string $version;

  /**
   * Constructs a new Software object.
   *
   * @param \DeltaQa\Cms\Core\Model\UpdateKind $kind
   *   What it is.
   * @param string $key
   *   What names it from one update to the next: the file of a plugin, a
   *   machine name.
   * @param string $name
   *   Its name for a person. Its key stands for a blank one.
   * @param string|null $version
   *   Its version. NULL, or blank, when its files say none now: it has none, or
   *   an update is replacing them. What is known of it is then kept, and
   *   nothing is said.
   * @param bool $active
   *   Whether the site runs it. What it does not run is followed only while an
   *   update of it waits to be said.
   * @param bool $automatic
   *   Whether the CMS installed this version by itself, with no person in the
   *   admin.
   */
  public function __construct(
    public readonly UpdateKind $kind,
    public readonly string $key,
    string $name,
    ?string $version,
    public readonly bool $active = TRUE,
    public readonly bool $automatic = FALSE,
  ) {
    $this->name = trim($name) === '' ? $key : $name;
    $this->version = $version === NULL || trim($version) === '' ? NULL : trim($version);
  }

}
