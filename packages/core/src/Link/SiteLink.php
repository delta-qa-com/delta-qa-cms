<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Link;

use DeltaQa\Cms\Core\ClockInterface;
use DeltaQa\Cms\Core\CmsApiClient;
use DeltaQa\Cms\Core\Endpoint;
use DeltaQa\Cms\Core\Exception\AccessNotWithdrawnException;
use DeltaQa\Cms\Core\Exception\ConnectionLostException;
use DeltaQa\Cms\Core\Exception\DeltaQaException;
use DeltaQa\Cms\Core\Exception\SiteNotFoundException;
use DeltaQa\Cms\Core\Exception\SiteNotLinkedException;
use DeltaQa\Cms\Core\Failure\FailureKind;
use DeltaQa\Cms\Core\Http\HttpTransportInterface;
use DeltaQa\Cms\Core\Model\AutoVerify;
use DeltaQa\Cms\Core\Model\Photo;
use DeltaQa\Cms\Core\Model\Site;
use DeltaQa\Cms\Core\Model\SiteDeclarations;
use DeltaQa\Cms\Core\Model\Update;
use DeltaQa\Cms\Core\OAuth\Connection;
use DeltaQa\Cms\Core\OAuth\ConnectionStoreInterface;
use DeltaQa\Cms\Core\OAuth\OAuthClient;
use DeltaQa\Cms\Core\OAuth\OAuthTokenSource;
use DeltaQa\Cms\Core\Updates\UntoldUpdates;

/**
 * The link between this site and the one Delta-QA holds for it.
 *
 * It makes every call on the site, and holds what the extension remembers of
 * it.
 *
 * A copy of the site, a staging or a laptop, was copied with what the site
 * remembers. It is told by its address: there, nothing is called, renewed nor
 * withdrawn in the name of the original.
 *
 * A link that opens nothing any more, since the site was removed at Delta-QA or
 * its access withdrawn, is forgotten by the first call that meets it. Its
 * reason is kept, see unlinked().
 *
 * Several processes of the CMS share the link: a page of the admin, the
 * deferred task. A call may wait long enough for a person to connect the site
 * again meanwhile. Whatever changes the link erases Kept::Site before the
 * connection changes, and writes it after: read again, it says whether the link
 * is still the one a call was made on.
 */
final class SiteLink {

  /**
   * What leaves with the link.
   *
   * The versions told stay: what moves before the next link is said once it is
   * made.
   */
  private const OF_THE_LINK = [
    Kept::Site, Kept::Declared, Kept::Launch, Kept::Judgement, Kept::FailedCheck, Kept::Waiting, Kept::Refused,
  ];

  /**
   * Since when an access is unused for too long: it is to be used again.
   */
  private const UNUSED = '-7 days';

  /**
   * The calls made to Delta-QA with the connection of the site.
   */
  private readonly CmsApiClient $api;

  /**
   * Constructs a new SiteLink object.
   *
   * @param \DeltaQa\Cms\Core\Endpoint $endpoint
   *   The Delta-QA the extension talks to.
   * @param \DeltaQa\Cms\Core\Http\HttpTransportInterface $transport
   *   What sends an HTTP request.
   * @param \DeltaQa\Cms\Core\OAuth\OAuthClient $oauth
   *   What renews and withdraws a connection.
   * @param \DeltaQa\Cms\Core\OAuth\ConnectionStoreInterface $connections
   *   Where the access of the site is kept, sealed.
   * @param \DeltaQa\Cms\Core\Link\MemoryInterface $memory
   *   What to remember from one request to the next.
   * @param \DeltaQa\Cms\Core\Link\SiteDescriptionInterface $description
   *   What the CMS says of its site.
   * @param \DeltaQa\Cms\Core\ClockInterface $clock
   *   The present.
   * @param \Closure(\DeltaQa\Cms\Core\Exception\DeltaQaException): void $log
   *   Writes in the log of the CMS a failure no one is there to read.
   */
  public function __construct(
    private readonly Endpoint $endpoint,
    HttpTransportInterface $transport,
    private readonly OAuthClient $oauth,
    private readonly ConnectionStoreInterface $connections,
    private readonly MemoryInterface $memory,
    private readonly SiteDescriptionInterface $description,
    private readonly ClockInterface $clock,
    private readonly \Closure $log,
  ) {
    $this->api = new CmsApiClient($endpoint, new OAuthTokenSource($connections, $oauth, $clock), $transport);
  }

  /**
   * Returns the site at Delta-QA this one is linked to.
   *
   * It changes from one call to the next: a call may find the link lost, or
   * made again by another process.
   *
   * @return \DeltaQa\Cms\Core\Link\LinkedSite|null
   *   The site. NULL when this one is not linked to this Delta-QA: never
   *   linked, no longer, or a copy of the one that is.
   *
   * @phpstan-impure
   */
  public function linked(): ?LinkedSite {
    $site = $this->remembered();

    return $site !== NULL && $site->isAt($this->description->address()) ? $site : NULL;
  }

  /**
   * Returns the site linked at another address than this one.
   *
   * It is the site this one is a copy of, or this very site before it moved.
   *
   * @return \DeltaQa\Cms\Core\Link\LinkedSite|null
   *   The site. NULL where it is linked, and when nothing here ever was.
   */
  public function elsewhere(): ?LinkedSite {
    return $this->linked() === NULL ? $this->remembered() : NULL;
  }

  /**
   * Returns why a site that was linked is no longer.
   *
   * @return \DeltaQa\Cms\Core\Link\Unlinked|null
   *   The reason. NULL when the site is linked, or never was.
   */
  public function unlinked(): ?Unlinked {
    if ($this->remembered() !== NULL) {
      return $this->elsewhere() === NULL ? NULL : Unlinked::AddressChanged;
    }
    $reason = $this->memory->read(Kept::Unlinked)['reason'] ?? NULL;

    return is_string($reason) ? Unlinked::tryFrom($reason) : NULL;
  }

  /**
   * Returns what tells this reason from the same one come back.
   *
   * A person who knows why the site is not linked may hide it. The next loss of
   * the link is another one to say, and so is the next copy of the site.
   *
   * @return string|null
   *   When the link was lost. On a copy, the site it is a copy of, and the
   *   address it answers at. NULL when unlinked() gives no reason.
   */
  public function unlinkedMark(): ?string {
    $elsewhere = $this->elsewhere();
    if ($elsewhere !== NULL) {
      return $elsewhere->id . ' ' . SiteAddress::fingerprint((string) $this->description->address());
    }
    $since = $this->memory->read(Kept::Unlinked)['since'] ?? NULL;

    return is_int($since) ? (string) $since : NULL;
  }

  /**
   * Reads the state of the site at Delta-QA.
   *
   * It keeps what the admin says of the last check: that it waits for a
   * judgement, or could not finish.
   *
   * @throws \DeltaQa\Cms\Core\Exception\DeltaQaException
   *   When the site cannot be read.
   */
  public function readSite(): Site {
    $site = $this->ask(static fn (LinkedSite $linked, CmsApiClient $api): Site => $api->readSite($linked->id));
    if ($this->launched()?->isUnderWay($site, $this->clock->now()) === FALSE) {
      $this->memory->forget(Kept::Launch);
    }
    $this->keep(Kept::Judgement, Judgement::of($site, $this->judgement())?->toArray());
    $this->keep(Kept::FailedCheck, $this->statusOf($site) === CheckStatus::Failed ? FailedCheck::of($site)?->toArray() : NULL);
    $refused = UntoldUpdates::fromArray($this->memory->read(Kept::Refused) ?? []);
    if ($refused?->isFollowedBy($site->lastVerification) === TRUE) {
      $this->memory->forget(Kept::Refused);
    }

    return $site;
  }

  /**
   * Reads the state of the site from a deferred task.
   *
   * The pages of the admin then say it without waiting for Delta-QA. When it
   * cannot be read, the one read before stays, and the log says why.
   *
   * @return bool
   *   Whether it was read.
   *
   * @phpstan-impure
   */
  public function refresh(): bool {
    return $this->inTheBackground(function (): void {
      $this->readSite();
    });
  }

  /**
   * Keeps the access of the site open, from a deferred task.
   *
   * Delta-QA closes an access that stays unused. A site without any update,
   * that no one administers, would lose it without a word, and its next update
   * would not be checked: the site is read once nothing was asked of Delta-QA
   * for a week.
   */
  public function keepAccess(): void {
    if ($this->ownConnection()?->expiresBefore($this->clock->now()->modify(self::UNUSED)) === TRUE) {
      $this->refresh();
    }
  }

  /**
   * Returns where the last check of the site stands.
   *
   * @param \DeltaQa\Cms\Core\Model\Site $site
   *   The site, as readSite() has just read it.
   *
   * @return \DeltaQa\Cms\Core\Link\CheckStatus
   *   The status of its last check.
   */
  public function statusOf(Site $site): CheckStatus {
    return CheckStatus::of($site, $this->launched(), $this->clock->now());
  }

  /**
   * Returns the last check read, while it waits for a judgement.
   *
   * Nothing is asked of Delta-QA.
   */
  public function judgement(): ?Judgement {
    $kept = $this->memory->read(Kept::Judgement);

    return $kept === NULL || $this->linked() === NULL ? NULL : Judgement::fromArray($kept);
  }

  /**
   * Returns the latest check read, when it could not finish.
   *
   * Nothing is asked of Delta-QA.
   */
  public function failedCheck(): ?FailedCheck {
    $kept = $this->memory->read(Kept::FailedCheck);

    return $kept === NULL || $this->linked() === NULL ? NULL : FailedCheck::fromArray($kept);
  }

  /**
   * Sets which updates launch a check by themselves.
   *
   * @throws \DeltaQa\Cms\Core\Exception\DeltaQaException
   *   When the boxes of the site could not be set.
   */
  public function setAutoVerify(AutoVerify $boxes): void {
    $this->ask(static fn (LinkedSite $linked, CmsApiClient $api) => $api->setAutoVerify($linked->id, $boxes));
  }

  /**
   * Checks the site now, whatever its boxes.
   *
   * @throws \DeltaQa\Cms\Core\Exception\DeltaQaException
   *   When no check could be launched.
   */
  public function verifyNow(): void {
    $before = $this->readSite();
    $this->ask(static fn (LinkedSite $linked, CmsApiClient $api) => $api->verifyNow($linked->id));
    $this->isLaunched($before);
  }

  /**
   * Says that an update of the site has finished.
   *
   * @param \DeltaQa\Cms\Core\Model\Update $update
   *   The update.
   * @param \DeltaQa\Cms\Core\Model\Site $before
   *   The site, as readSite() has just read it.
   *
   * @return bool
   *   Whether the update launched a check. It does not when the box of its kind
   *   is unticked, or when the site is suspended or archived at Delta-QA.
   *
   * @throws \DeltaQa\Cms\Core\Exception\DeltaQaException
   *   When Delta-QA refuses the update, or cannot be reached.
   */
  public function updateFinished(Update $update, Site $before): bool {
    if ($this->ask(static fn (LinkedSite $linked, CmsApiClient $api) => $api->updateFinished($linked->id, $update)) === NULL) {
      return FALSE;
    }
    $this->isLaunched($before);

    return TRUE;
  }

  /**
   * Reads the latest screenshot of the home page of the site, in small.
   *
   * @throws \DeltaQa\Cms\Core\Exception\SitePhotoNotFoundException
   *   When no check has taken one yet.
   * @throws \DeltaQa\Cms\Core\Exception\DeltaQaException
   *   When the image cannot be read.
   */
  public function homePhoto(): Photo {
    return $this->ask(static fn (LinkedSite $linked, CmsApiClient $api): Photo => $api->readPhoto($linked->id, $linked->url));
  }

  /**
   * Declares the site again, from a deferred task, when it changed.
   *
   * It is its name, its version, its language or its time zone. What could not
   * be sent is sent at the next call, and the log says why. What Delta-QA
   * refuses for good is not sent again until it changes.
   */
  public function declareIfChanged(): void {
    if ($this->linked() !== NULL) {
      $this->inTheBackground($this->declare(...));
    }
  }

  /**
   * Makes a connection the one of the site.
   *
   * The connection it replaces is withdrawn, never the one of the site this
   * copy was made from.
   *
   * @param \DeltaQa\Cms\Core\OAuth\Connection $given
   *   What a person has just given.
   * @param string $id
   *   The site at Delta-QA.
   * @param string $url
   *   The address Delta-QA holds.
   * @param \DeltaQa\Cms\Core\Model\SiteDeclarations $declared
   *   What the site said when it was linked.
   *
   * @internal
   */
  public function establish(#[\SensitiveParameter] Connection $given, string $id, string $url, SiteDeclarations $declared): void {
    $replaced = $this->ownConnection();
    $this->forgetTheLink();
    $this->memory->forget(Kept::Unlinked);
    $this->connections->save($given);
    $linked = LinkedSite::at($this->description->address() ?? $url, $this->endpoint, $id, $url, $given->clientId);
    $this->memory->write(Kept::Site, $linked->toArray());
    $this->memory->write(Kept::Declared, $declared->toJson());
    if ($replaced !== NULL) {
      $this->withdraw($replaced);
    }
  }

  /**
   * Withdraws the access of this site, and forgets everything.
   *
   * The extension is being deleted.
   *
   * @return \DeltaQa\Cms\Core\Link\Unlinked|null
   *   Why the access stays open at Delta-QA: this copy answers at another
   *   address, or the keys of the CMS no longer open it. NULL when it was
   *   withdrawn, or when the site had none.
   */
  public function disconnect(): ?Unlinked {
    $left = $this->elsewhere() === NULL ? NULL : Unlinked::AddressChanged;
    $own = NULL;
    try {
      $own = $this->linked() === NULL ? NULL : $this->connections->load();
    }
    catch (ConnectionLostException $sealed) {
      $left = $sealed->reason;
    }
    foreach (Kept::cases() as $kept) {
      $this->memory->forget($kept);
    }
    $this->connections->forget();
    if ($own !== NULL) {
      $this->withdraw($own);
    }

    return $left;
  }

  /**
   * Withdraws a connection no one uses any more.
   *
   * The log says which could not be, and where a person withdraws it.
   *
   * @internal
   */
  public function withdraw(#[\SensitiveParameter] Connection $connection): void {
    try {
      $this->oauth->revoke($connection);
    }
    catch (DeltaQaException $failure) {
      ($this->log)(new AccessNotWithdrawnException($failure));
    }
  }

  /**
   * Makes a call on the link of this site.
   *
   * A link that opens nothing any more is lost, unless another process changed
   * it during the call: a link it made receives the call in turn, and one it
   * forgot is not lost twice.
   *
   * @param \Closure(\DeltaQa\Cms\Core\Link\LinkedSite, \DeltaQa\Cms\Core\CmsApiClient): T $call
   *   The call, given the linked site and the API.
   *
   * @return T
   *   What the call answers.
   *
   * @throws \DeltaQa\Cms\Core\Exception\DeltaQaException
   *   When the call fails, or when the site is not linked.
   *
   * @template T
   */
  private function ask(\Closure $call): mixed {
    $asked = $this->linked() ?? throw new SiteNotLinkedException('The site is not linked to Delta-QA');
    try {
      return $call($asked, $this->api);
    }
    catch (SiteNotFoundException | ConnectionLostException $failure) {
      $this->memory->refresh();
      $linked = $this->linked();
      if ($linked?->isLinkedAs($asked) === FALSE) {
        $this->connections->reload();

        return $this->ask($call);
      }
      if ($linked !== NULL) {
        $this->lose($failure);
      }

      throw $failure;
    }
  }

  /**
   * Declares the site again, when it changed since the last time.
   *
   * @throws \DeltaQa\Cms\Core\Exception\DeltaQaException
   *   When it could not be declared.
   */
  private function declare(): void {
    $declarations = $this->description->declarations();
    if ($declarations->toJson() === $this->memory->read(Kept::Declared)) {
      return;
    }
    try {
      $this->ask(static fn (LinkedSite $linked, CmsApiClient $api) => $api->declareSite($linked->id, $declarations));
    }
    catch (DeltaQaException $failure) {
      if ($failure->kind() === FailureKind::Refused) {
        $this->memory->write(Kept::Declared, $declarations->toJson());
      }

      throw $failure;
    }
    $this->memory->write(Kept::Declared, $declarations->toJson());
  }

  /**
   * Does what no one waits for: a failure goes to the log.
   *
   * @param \Closure(): void $task
   *   What to do.
   *
   * @return bool
   *   Whether it was done.
   */
  private function inTheBackground(\Closure $task): bool {
    try {
      $task();

      return TRUE;
    }
    catch (DeltaQaException $failure) {
      // A link that is lost is in the log already (lose()).
      if ($failure->kind() !== FailureKind::Unlinked) {
        ($this->log)($failure);
      }

      return FALSE;
    }
  }

  /**
   * Forgets a link that opens nothing any more, and keeps why.
   */
  private function lose(SiteNotFoundException|ConnectionLostException $failure): void {
    ($this->log)($failure);
    $reason = $failure instanceof ConnectionLostException ? $failure->reason : Unlinked::Removed;
    $left = $reason === Unlinked::Removed ? $this->ownConnection() : NULL;
    $this->forgetTheLink();
    $this->memory->write(Kept::Unlinked, ['reason' => $reason->value, 'since' => $this->clock->now()->getTimestamp()]);
    if ($left !== NULL) {
      $this->withdraw($left);
    }
  }

  /**
   * Forgets the link: the site first, its connection last.
   */
  private function forgetTheLink(): void {
    foreach (self::OF_THE_LINK as $kept) {
      $this->memory->forget($kept);
    }
    $this->connections->forget();
  }

  /**
   * Returns the connection this site holds in its own name.
   *
   * @return \DeltaQa\Cms\Core\OAuth\Connection|null
   *   The connection. NULL for the one copied with another site, and for one
   *   the keys of the CMS no longer open.
   */
  private function ownConnection(): ?Connection {
    if ($this->linked() === NULL) {
      return NULL;
    }
    try {
      return $this->connections->load();
    }
    catch (ConnectionLostException) {
      return NULL;
    }
  }

  /**
   * Returns the site kept here, wherever this copy of the site answers.
   *
   * @return \DeltaQa\Cms\Core\Link\LinkedSite|null
   *   The site. NULL when none is linked to this Delta-QA.
   */
  private function remembered(): ?LinkedSite {
    $kept = $this->memory->read(Kept::Site);
    $site = $kept === NULL ? NULL : LinkedSite::fromArray($kept);

    return $site !== NULL && $site->isLinkedTo($this->endpoint) ? $site : NULL;
  }

  /**
   * Returns the check launched from here, while its result is awaited.
   */
  private function launched(): ?LaunchedCheck {
    $kept = $this->memory->read(Kept::Launch);

    return $kept === NULL ? NULL : LaunchedCheck::fromArray($kept);
  }

  /**
   * Notes that a check is launched.
   *
   * Its result is awaited, and it covers what no check followed until now.
   */
  private function isLaunched(Site $before): void {
    $this->memory->write(Kept::Launch, LaunchedCheck::after($before, $this->clock->now())->toArray());
    $this->keep(Kept::FailedCheck, NULL);
    $this->keep(Kept::Refused, NULL);
  }

  /**
   * Keeps something, or forgets it, only when it changed.
   *
   * The CMS may hold in a cache the pages that show it.
   *
   * @param \DeltaQa\Cms\Core\Link\Kept $what
   *   The name it is kept under.
   * @param array<array-key, mixed>|null $value
   *   What to keep. NULL to forget it.
   */
  private function keep(Kept $what, ?array $value): void {
    if ($value === $this->memory->read($what)) {
      return;
    }
    if ($value === NULL) {
      $this->memory->forget($what);
    }
    else {
      $this->memory->write($what, $value);
    }
  }

}
