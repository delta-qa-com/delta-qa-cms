<?php

declare(strict_types=1);

namespace Drupal\delta_qa\Exception;

/**
 * The connection window came back, but this person started no connection here.
 *
 * Or started it more than Linking::PENDING_SECONDS seconds ago, or the window
 * already came back once.
 */
final class NoAuthorizationUnderWayException extends \RuntimeException {

}
