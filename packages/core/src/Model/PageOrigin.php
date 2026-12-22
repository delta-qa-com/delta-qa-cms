<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Model;

/**
 * Who put a page in the list.
 *
 * The extension proposed it, or a person added it.
 */
enum PageOrigin: string {

  case Extension = 'EXTENSION';
  case Person = 'PERSON';

}
