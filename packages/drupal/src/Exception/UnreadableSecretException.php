<?php

declare(strict_types=1);

namespace Drupal\delta_qa\Exception;

/**
 * A value the module sealed cannot be opened.
 *
 * The hash_salt of settings.php changed since: the site connects again.
 */
final class UnreadableSecretException extends \RuntimeException {

}
