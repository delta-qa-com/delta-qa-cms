<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Link;

/**
 * Why a site that was linked to Delta-QA is no longer.
 *
 * It is what the page of the extension says beside "Connect".
 */
enum Unlinked: string {

  // Someone removed the site in Delta-QA.
  case Removed = 'removed';

  // Delta-QA no longer accepts its access. It was withdrawn there, expired
  // unused, or was put back by a backup.
  case Withdrawn = 'withdrawn';

  // The secret keys of the CMS changed: what they sealed cannot be read.
  case KeysChanged = 'keys_changed';

  // The site answers at another address than the one it was linked at. It is a
  // copy, or a site that moved.
  case AddressChanged = 'address_changed';

}
