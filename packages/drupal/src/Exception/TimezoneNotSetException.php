<?php

declare(strict_types=1);

namespace Drupal\delta_qa\Exception;

/**
 * The site has no default time zone.
 *
 * Delta-QA visits the pages in the time zone of the site: the person chooses
 * one in Regional settings.
 */
final class TimezoneNotSetException extends \DomainException {

}
