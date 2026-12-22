<?php

declare(strict_types=1);

namespace Drupal\Tests\delta_qa\Support;

use Drupal\Core\Logger\RfcLoggerTrait;
use Drupal\Core\Logger\RfcLogLevel;
use Psr\Log\LoggerInterface;

/**
 * What the module writes in the log of the site, for a person to read.
 */
final class SiteLog implements LoggerInterface {

  use RfcLoggerTrait;

  /**
   * Constructs a new SiteLog object.
   *
   * @param \ArrayObject<int, string> $lines
   *   Where they go.
   */
  public function __construct(private readonly \ArrayObject $lines) {
  }

  /**
   * {@inheritdoc}
   */
  public function log($level, string|\Stringable $message, array $context = []): void {
    // What is less than a notice, a site in production does not keep.
    $read = [RfcLogLevel::ERROR, RfcLogLevel::WARNING, RfcLogLevel::NOTICE];
    if (($context['channel'] ?? NULL) !== 'delta_qa' || !in_array($level, $read, TRUE)) {
      return;
    }
    $said = [];
    foreach ($context as $name => $value) {
      if (is_string($value) && str_starts_with((string) $name, '@')) {
        $said[(string) $name] = $value;
      }
    }
    $this->lines->append(strtr((string) $message, $said));
  }

}
