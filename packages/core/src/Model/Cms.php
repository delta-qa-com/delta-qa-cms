<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Model;

/**
 * The CMS that runs the site.
 */
enum Cms: string {

  case Wordpress = 'WORDPRESS';
  case Drupal = 'DRUPAL';

}
