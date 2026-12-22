<?php

declare(strict_types=1);

namespace Drupal\delta_qa\Exception;

/**
 * The site is in maintenance mode: its first check would only see that page.
 */
final class SiteInMaintenanceException extends \RuntimeException {

}
