<?php

/**
 * @file
 * Stands for a PHP without its sodium extension, as the module sees it.
 */

declare(strict_types=1);

namespace Drupal\delta_qa;

use Drupal\Tests\delta_qa\Kernel\WithoutSodiumTest;

/**
 * PHP calls this one, in the namespace of the module, instead of its own.
 */
function function_exists(string $function): bool {
  return \function_exists($function) && (WithoutSodiumTest::$sodium || !str_starts_with($function, 'sodium_'));
}
