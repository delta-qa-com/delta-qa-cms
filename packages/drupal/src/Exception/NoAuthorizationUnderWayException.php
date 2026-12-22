<?php

declare(strict_types=1);

namespace Drupal\delta_qa\Exception;

/**
 * The connection window came back, but this person opened none.
 *
 * Or opened it too long ago, or it already came back once: see
 * \Drupal\delta_qa\ConnectionWindow.
 */
final class NoAuthorizationUnderWayException extends \RuntimeException {

}
