<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Failure;

/**
 * What a failure asks for.
 *
 * It is to wait, to connect the site again, to give the access back, or nothing
 * the extension can do. Every failure of the core has one, see
 * \DeltaQa\Cms\Core\Exception\DeltaQaException::kind().
 */
enum FailureKind: string {

  // Delta-QA cannot answer now: the same call may succeed later.
  case Passing = 'passing';

  // The site has no link with Delta-QA any more: a person connects it again.
  case Unlinked = 'unlinked';

  // The site is linked, but its access is refused. A role was withdrawn, or a
  // token refused. The access may come back.
  case AccessRefused = 'access_refused';

  // The same call would be refused again.
  case Refused = 'refused';

}
