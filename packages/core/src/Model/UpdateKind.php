<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Model;

/**
 * What an update moved.
 *
 * It is the CMS itself, one extension or more (a plugin, a module), or the
 * theme. Each kind has its box, see \DeltaQa\Cms\Core\Model\AutoVerify.
 */
enum UpdateKind: string {

  case Core = 'CORE';
  case Extension = 'EXTENSION';
  case Theme = 'THEME';

}
