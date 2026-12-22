<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Updates;

use DeltaQa\Cms\Core\ClockInterface;
use DeltaQa\Cms\Core\Exception\ApiException;
use DeltaQa\Cms\Core\Exception\DeltaQaException;
use DeltaQa\Cms\Core\Exception\ErrorCode;
use DeltaQa\Cms\Core\Exception\SiteVerificationBusyException;
use DeltaQa\Cms\Core\Failure\Failure;
use DeltaQa\Cms\Core\Failure\FailureKind;
use DeltaQa\Cms\Core\Link\Kept;
use DeltaQa\Cms\Core\Link\MemoryInterface;
use DeltaQa\Cms\Core\Link\SiteLink;
use DeltaQa\Cms\Core\Model\AutoVerify;
use DeltaQa\Cms\Core\Model\Site;
use DeltaQa\Cms\Core\Model\Update;

/**
 * Tells Delta-QA the updates of the site, whatever made them.
 *
 * The versions of the files of the site are compared with those told last, see
 * \DeltaQa\Cms\Core\Updates\ToldVersions.
 *
 * What Delta-QA cannot take now, since it is out of reach or already checks the
 * site, is told again until it answers. What it refuses is kept, for the page
 * of the extension to say, until a check follows. A deferred task of the CMS
 * calls it.
 */
final class UpdateReporter {

  /**
   * How often what Delta-QA could not take is told again at first.
   */
  private const RETRY_SECONDS = 300;

  /**
   * How long it is told again that often: then, it is every hour.
   */
  private const SOON_SECONDS = 7200;

  private const LATER_SECONDS = 3600;

  /**
   * Constructs a new UpdateReporter object.
   *
   * @param \DeltaQa\Cms\Core\Link\SiteLink $link
   *   The link of the site.
   * @param \DeltaQa\Cms\Core\Updates\SoftwareInventoryInterface $inventory
   *   The software of the site, with its versions.
   * @param \DeltaQa\Cms\Core\Updates\ToldVersions $told
   *   The versions Delta-QA was told.
   * @param \DeltaQa\Cms\Core\Link\MemoryInterface $memory
   *   What to remember from one request to the next.
   * @param \DeltaQa\Cms\Core\ClockInterface $clock
   *   The present.
   * @param \Closure(\DeltaQa\Cms\Core\Exception\DeltaQaException): void $log
   *   Writes in the log of the CMS a failure no one is there to read.
   */
  public function __construct(
    private readonly SiteLink $link,
    private readonly SoftwareInventoryInterface $inventory,
    private readonly ToldVersions $told,
    private readonly MemoryInterface $memory,
    private readonly ClockInterface $clock,
    private readonly \Closure $log,
  ) {
  }

  /**
   * Tells what moved since the last time, once its next try has come.
   *
   * When nothing moves for long, the access of the site is kept open for the
   * next update.
   *
   * @return int|null
   *   In how many seconds to call it again. NULL when nothing waits to be told.
   */
  public function report(): ?int {
    if ($this->link->linked() === NULL) {
      return NULL;
    }
    if (($this->secondsLeft() ?? 0) === 0) {
      $this->tellWhatMoved();
    }
    $this->link->keepAccess();

    return $this->secondsLeft();
  }

  /**
   * Checks the site now, at the request of a person.
   *
   * What moved is told first: the check then names it.
   *
   * @throws \DeltaQa\Cms\Core\Exception\DeltaQaException
   *   When no check could be launched.
   */
  public function checkNow(): void {
    if ($this->link->linked() === NULL || !$this->tellWhatMoved()) {
      $this->link->verifyNow();
    }
  }

  /**
   * Returns the updates Delta-QA has not been able to take.
   *
   * They are told again by themselves.
   *
   * @return \DeltaQa\Cms\Core\Updates\UntoldUpdates|null
   *   The updates. NULL when there is nothing to say of them: while a check is
   *   under way, they are told once it is over.
   */
  public function waiting(): ?UntoldUpdates {
    $waiting = $this->kept(Kept::Waiting);
    $busy = $waiting?->failure->code === ErrorCode::SiteVerificationBusy->value;

    return $waiting === NULL || ($busy && $this->now() - $waiting->since < self::SOON_SECONDS) ? NULL : $waiting;
  }

  /**
   * Returns the updates that wait, once a person must learn of them.
   *
   * They are said wherever the site is updated: Delta-QA has not taken them for
   * two hours, or refuses the access of the site.
   */
  public function late(): ?UntoldUpdates {
    $waiting = $this->waiting();
    $soon = $waiting?->failure->kind === FailureKind::Passing && $this->now() - $waiting->since < self::SOON_SECONDS;

    return $soon ? NULL : $waiting;
  }

  /**
   * Returns the updates Delta-QA refused.
   *
   * @return \DeltaQa\Cms\Core\Updates\UntoldUpdates|null
   *   The updates. NULL once a check has followed them.
   */
  public function refused(): ?UntoldUpdates {
    return $this->kept(Kept::Refused);
  }

  /**
   * Tells what moved, when something did.
   *
   * @return bool
   *   Whether a check is launched.
   */
  private function tellWhatMoved(): bool {
    $installed = $this->inventory->installed();
    if ($this->told->none()) {
      $this->told->cover($installed);

      return FALSE;
    }
    $launched = FALSE;
    $before = NULL;
    try {
      if ($this->told->moves($installed) !== []) {
        $before = $this->link->readSite();
        $this->noteWhatWasTaken($this->told->moves($installed), $before);
        foreach (self::inCalls($this->told->moves($installed), $before->autoVerify) as $call) {
          $launched = $this->tell($call, $before, $launched);
        }
      }
      $this->memory->forget(Kept::Waiting);
    }
    catch (DeltaQaException $failure) {
      $this->tellAgainLater($this->told->moves($installed), $failure, $before);
    }

    return $launched;
  }

  /**
   * Notes the updates Delta-QA took without its answer arriving.
   *
   * The check that names them answers for it.
   *
   * @param list<\DeltaQa\Cms\Core\Updates\Move> $moves
   *   What moved.
   * @param \DeltaQa\Cms\Core\Model\Site $site
   *   The site, as it has just been read.
   */
  private function noteWhatWasTaken(array $moves, Site $site): void {
    $last = $site->lastVerification;
    if ($last !== NULL && $this->kept(Kept::Waiting)?->isFollowedBy($last) === TRUE) {
      $this->told->said(array_values(array_filter($moves, static fn (Move $move): bool => $last->names($move->item()))));
    }
  }

  /**
   * Tells what one call says.
   *
   * @param non-empty-list<\DeltaQa\Cms\Core\Updates\Move> $call
   *   What moved.
   * @param \DeltaQa\Cms\Core\Model\Site $before
   *   The site, as it has just been read.
   * @param bool $launched
   *   Whether what moved launched a check a moment ago: it visits this too.
   *
   * @return bool
   *   Whether a check visits what moved.
   *
   * @throws \DeltaQa\Cms\Core\Exception\DeltaQaException
   *   When Delta-QA may take it later.
   */
  private function tell(array $call, Site $before, bool $launched): bool {
    $boxes = $before->autoVerify;
    $ticked = array_filter($call, static fn (Move $move): bool => $boxes->launches($move->software->kind));
    $automatic = array_filter($ticked, static fn (Move $move): bool => $move->software->automatic);
    $update = new Update($call[0]->software->kind, $automatic !== [], array_map(static fn (Move $move) => $move->item(), $call));
    try {
      $taken = $this->link->updateFinished($update, $before);
      $launched = $launched || $taken;
      if (!$taken && $ticked !== []) {
        // Its box is ticked, and it launches nothing: the site is suspended or
        // archived at Delta-QA.
        $this->keepRefused($call, new Failure(FailureKind::Refused, ErrorCode::SiteNotActive->value), $before);
      }
    }
    catch (SiteVerificationBusyException $busy) {
      if (!$launched) {
        throw $busy;
      }
    }
    catch (DeltaQaException $failure) {
      if ($failure->kind() !== FailureKind::Refused) {
        throw $failure;
      }
      ($this->log)($failure);
      $this->keepRefused($call, Failure::of($failure), $before);
    }
    $this->told->said($call);

    return $launched;
  }

  /**
   * Keeps what Delta-QA refused, for a person to read.
   *
   * @param non-empty-list<\DeltaQa\Cms\Core\Updates\Move> $call
   *   What moved.
   * @param \DeltaQa\Cms\Core\Failure\Failure $why
   *   Why Delta-QA refused it.
   * @param \DeltaQa\Cms\Core\Model\Site $site
   *   The site, as it was read before.
   */
  private function keepRefused(array $call, Failure $why, Site $site): void {
    $this->memory->write(Kept::Refused, UntoldUpdates::refused($call, $why, $this->now(), self::lastCheck($site), $this->refused())->toArray());
  }

  /**
   * Keeps what is to be told again, and plans when.
   *
   * @param list<\DeltaQa\Cms\Core\Updates\Move> $moves
   *   What is still to be told.
   * @param \DeltaQa\Cms\Core\Exception\DeltaQaException $failure
   *   Why Delta-QA could not take it.
   * @param \DeltaQa\Cms\Core\Model\Site|null $asked
   *   The site, as it was read before Delta-QA was asked to take it. NULL when
   *   it was not asked.
   */
  private function tellAgainLater(array $moves, DeltaQaException $failure, ?Site $asked): void {
    if ($failure->kind() === FailureKind::Unlinked) {
      // The link is lost, and its reason kept: what moved is told once the site
      // is linked again.
      return;
    }
    $now = $this->now();
    $before = $this->kept(Kept::Waiting);
    $why = Failure::of($failure);
    if ($before === NULL || $before->failure->kind !== $why->kind || $before->failure->code !== $why->code) {
      ($this->log)($failure);
    }
    // A clock put back leaves in the future what was noted before.
    $since = min($before->since ?? $now, $now);
    $told = $failure instanceof ApiException ? $failure->retryAfter ?? 0 : 0;
    $wait = $failure->kind() === FailureKind::Passing && $now - $since < self::SOON_SECONDS
      ? min(max($told, self::RETRY_SECONDS), self::LATER_SECONDS)
      : self::LATER_SECONDS;
    $askedAfter = $asked === NULL ? $before?->askedAfter : self::lastCheck($asked);
    $this->memory->write(Kept::Waiting, UntoldUpdates::waiting($moves, $why, $since, $now + $wait, $askedAfter)->toArray());
  }

  /**
   * Returns the seconds left before the next try.
   *
   * @return int|null
   *   The seconds, 0 when the try has come. NULL when nothing waits.
   */
  private function secondsLeft(): ?int {
    $retryAt = $this->kept(Kept::Waiting)?->retryAt;
    if ($retryAt === NULL) {
      return NULL;
    }
    $left = $retryAt - $this->now();

    // No wait is that long: the clock was put back.
    return $left > self::LATER_SECONDS ? 0 : max(0, $left);
  }

  /**
   * Splits what moved into calls.
   *
   * What moved together is one update, and one check visits it. Delta-QA reads
   * its kind only to know whether a box launches the check: what a ticked box
   * holds is said first, Update::MAX_ITEMS by call.
   *
   * @param list<\DeltaQa\Cms\Core\Updates\Move> $moves
   *   What moved.
   * @param \DeltaQa\Cms\Core\Model\AutoVerify $boxes
   *   Which updates launch a check by themselves.
   *
   * @return list<non-empty-list<\DeltaQa\Cms\Core\Updates\Move>>
   *   What each call says.
   */
  private static function inCalls(array $moves, AutoVerify $boxes): array {
    usort($moves, static fn (Move $one, Move $other): int => $boxes->launches($other->software->kind) <=> $boxes->launches($one->software->kind));

    return array_chunk($moves, Update::MAX_ITEMS);
  }

  /**
   * Returns the last check finished, '' when there was none.
   */
  private static function lastCheck(Site $site): string {
    return $site->lastVerification->id ?? '';
  }

  /**
   * Returns the updates kept under a name.
   *
   * @param \DeltaQa\Cms\Core\Link\Kept $what
   *   The name.
   *
   * @return \DeltaQa\Cms\Core\Updates\UntoldUpdates|null
   *   The updates. NULL on a copy of the site at another address: what it keeps
   *   is of the original.
   */
  private function kept(Kept $what): ?UntoldUpdates {
    $kept = $this->link->linked() === NULL ? NULL : $this->memory->read($what);

    return $kept === NULL ? NULL : UntoldUpdates::fromArray($kept);
  }

  /**
   * Returns the present moment, in seconds since the epoch.
   */
  private function now(): int {
    return $this->clock->now()->getTimestamp();
  }

}
