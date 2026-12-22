<?php

declare(strict_types=1);

namespace Drupal\delta_qa;

/**
 * What keeps the whole module from working, in the PHP that runs it.
 *
 * The pages of a site and its cron may run with another PHP, and read other
 * settings: what stops the module in one may not stop it in the other.
 */
enum Obstacle: string {

  // This PHP has no sodium extension: no secret can be sealed, nor opened.
  case NoSodium = 'no sodium';

  // The address of Delta-QA in settings.php is not a web address.
  case Nowhere = 'nowhere';

  // A run of cron did not reach its end: it stopped on its way, or could not
  // read what the pages keep. Only CronRuns says it, here() never does.
  case Unfinished = 'unfinished';

  /**
   * What stops the module here.
   *
   * @return self|null
   *   NULL when it can work.
   */
  public static function here(): ?self {
    return match (TRUE) {
      !SecretBox::isUsable() => self::NoSodium,
      AppUrl::endpoint() === NULL => self::Nowhere,
      default => NULL,
    };
  }

}
