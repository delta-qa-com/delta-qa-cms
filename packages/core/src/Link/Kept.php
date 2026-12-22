<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Link;

/**
 * What the extension keeps about its site, each under its name.
 *
 * The deletion of the extension forgets every case: a value kept outside this
 * list would be left behind.
 */
enum Kept: string {

  // The site at Delta-QA. It is its identifier, its address, and the Delta-QA
  // it is linked to.
  case Site = 'site';

  // Why the site is no longer linked, and since when.
  case Unlinked = 'unlinked';

  // What the site said last: its name, version, language and time zone.
  case Declared = 'declared';

  // The check launched from here, until its result is read.
  case Launch = 'launch';

  // The last check, while it waits for a judgement.
  case Judgement = 'judgement';

  // The latest check, when it could not finish.
  case FailedCheck = 'failed_check';

  // The versions Delta-QA was told.
  case Told = 'told';

  // What moved and could not be said yet: it is said again.
  case Waiting = 'waiting';

  // What moved and Delta-QA refused: no check followed it.
  case Refused = 'refused';

}
