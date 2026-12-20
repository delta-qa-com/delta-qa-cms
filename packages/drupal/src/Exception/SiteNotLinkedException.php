<?php

declare(strict_types=1);

namespace Drupal\delta_qa\Exception;

/**
 * A call to Delta-QA about this site, while the site is not linked.
 *
 * No one connected it, or Delta-QA no longer holds it.
 */
final class SiteNotLinkedException extends \LogicException {

}
