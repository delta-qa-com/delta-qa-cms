<?php

declare(strict_types=1);

namespace Drupal\delta_qa\Exception;

/**
 * The admin of this site cannot receive the return of the connection window.
 *
 * See \Drupal\delta_qa\ReturnAddressPolicy.
 */
final class ReturnAddressRefusedException extends \RuntimeException {

}
