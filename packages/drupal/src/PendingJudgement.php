<?php

declare(strict_types=1);

namespace Drupal\delta_qa;

use DeltaQa\Cms\Core\Exception\ApiException;
use DeltaQa\Cms\Core\Exception\DeltaQaException;
use DeltaQa\Cms\Core\Exception\SiteNotFoundException;
use DeltaQa\Cms\Core\Model\Site;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Cache\CacheTagsInvalidatorInterface;
use Drupal\Core\State\StateInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\delta_qa\Exception\SiteNotLinkedException;
use Drupal\delta_qa\Exception\UnreadableSecretException;
use Psr\Log\LoggerInterface;

/**
 * Says in the admin that the last verification waits for a judgement.
 *
 * A warning message on every page of the admin, and a « 1 » in the toolbar.
 * No page of the admin waits for Delta-QA: the pages read the state the module
 * keeps. Once a page of the admin is sent, and at each cron, the state older
 * than FRESH_SECONDS is read again; the page of the module, which reads the
 * site anyway, keeps what it read. The message so shows at most two minutes
 * and one page late, and leaves as late once the judgement is given in
 * Delta-QA. Delta-QA out of reach, the state read before stays and the failure
 * is written in the log.
 */
final class PendingJudgement {

  use StringTranslationTrait;

  /**
   * The last verification, while it waits for a judgement; absent otherwise.
   */
  public const KEY = 'delta_qa.judgement';

  /**
   * When the state was read last.
   */
  public const READ_KEY = 'delta_qa.judgement_read';

  public const FRESH_SECONDS = 120;

  /**
   * What the pages that show the state depend on.
   */
  public const CACHE_TAG = 'delta_qa_judgement';

  public function __construct(
    private readonly Linking $linking,
    private readonly StateInterface $state,
    private readonly LoggerInterface $logger,
    private readonly TimeInterface $time,
    private readonly CacheTagsInvalidatorInterface $tags,
  ) {
  }

  /**
   * Reads the state again when it is no longer fresh.
   */
  public function refreshIfStale(): void {
    $read = $this->state->get(self::READ_KEY);
    if ($this->linking->linkedSite() === NULL || (is_int($read) && $this->time->getCurrentTime() - $read < self::FRESH_SECONDS)) {
      return;
    }
    $this->refresh();
  }

  /**
   * Reads the site at Delta-QA and keeps whether it waits for a judgement.
   */
  public function refresh(): void {
    $this->state->set(self::READ_KEY, $this->time->getCurrentTime());
    try {
      $site = $this->linking->readSite();
    }
    catch (SiteNotFoundException | SiteNotLinkedException) {
      // The site is no longer linked: the page of the module says it, the
      // admin says nothing more.
      $this->forget();
      return;
    }
    catch (DeltaQaException | UnreadableSecretException $failure) {
      $this->logger->warning('The last verification was not read (@failure@ticket); the admin shows the state read before.', [
        '@failure' => (new \ReflectionClass($failure))->getShortName(),
        '@ticket' => $failure instanceof ApiException ? ', ' . $failure->errorCode . ', ticket ' . $failure->ticket : '',
      ]);
      return;
    }
    $this->remember($site);
  }

  /**
   * Keeps the state of the site just read at Delta-QA.
   */
  public function remember(Site $site): void {
    $this->state->set(self::READ_KEY, $this->time->getCurrentTime());
    $last = $site->lastVerification;
    if ($last === NULL || !$last->isPending()) {
      $this->forget();
      return;
    }
    $state = ['pages' => $last->pendingPages, 'launches' => $last->launches, 'url' => $last->url];
    if ($this->state->get(self::KEY) !== $state) {
      $this->state->set(self::KEY, $state);
      $this->tags->invalidateTags([self::CACHE_TAG]);
    }
  }

  /**
   * The last verification, while it waits for a judgement.
   *
   * @return array{pages: int, launches: list<string>, url: string}|null
   *   Its pages that changed, the updates that launched it, its address.
   */
  public function state(): ?array {
    if ($this->linking->linkedSite() === NULL) {
      return NULL;
    }
    $state = $this->state->get(self::KEY);
    if (
      !is_array($state) || !is_int($state['pages'] ?? NULL) || !is_string($state['url'] ?? NULL)
      || !is_array($state['launches'] ?? NULL) || !array_is_list($state['launches'])
    ) {
      return NULL;
    }
    $launches = [];
    foreach ($state['launches'] as $launch) {
      if (!is_string($launch)) {
        return NULL;
      }
      $launches[] = $launch;
    }
    return ['pages' => $state['pages'], 'launches' => $launches, 'url' => $state['url']];
  }

  /**
   * The sentence of the message.
   *
   * @param array{pages: int, launches: list<string>, url: string} $state
   *   The last verification.
   *
   * @return \Drupal\Core\StringTranslation\TranslatableMarkup
   *   « Delta-QA: a page changed after Token 8.x-1.18. It is up to you to say
   *   whether it is an evolution or a regression. »
   */
  public function sentence(array $state): TranslatableMarkup {
    $pages = $state['pages'];
    $updates = self::updates($state['launches']);
    $verdict = $this->t('It is up to you to say whether it is an evolution or a regression.');
    if ($updates === '') {
      return $pages === 1
        ? $this->t('Delta-QA: a page changed at the latest verification. @verdict', ['@verdict' => $verdict])
        : $this->formatPlural($pages, 'Delta-QA: 1 page changed at the latest verification. @verdict', 'Delta-QA: @count pages changed at the latest verification. @verdict', ['@verdict' => $verdict]);
    }
    $arguments = ['@updates' => $updates, '@verdict' => $verdict];
    return $pages === 1
      ? $this->t('Delta-QA: a page changed after @updates. @verdict', $arguments)
      : $this->formatPlural(
        $pages,
        'Delta-QA: 1 page changed after @updates. @verdict',
        'Delta-QA: @count pages changed after @updates. @verdict',
        $arguments,
      );
  }

  /**
   * Forgets the state: nothing waits for a judgement.
   */
  public function forget(): void {
    if ($this->state->get(self::KEY) !== NULL) {
      $this->state->delete(self::KEY);
      $this->tags->invalidateTags([self::CACHE_TAG]);
    }
  }

  /**
   * Each update by its new version.
   *
   * @param list<string> $launches
   *   Each as the module named it: « Token 8.x-1.17 → 8.x-1.18 ».
   *
   * @return string
   *   For instance « Token 8.x-1.18, Drupal 11.5.2 ».
   */
  private static function updates(array $launches): string {
    $named = [];
    foreach ($launches as $launch) {
      $named[] = preg_replace('/ \S* → (\S+)(?=, |$)/u', ' $1', $launch)
        ?? throw new \UnexpectedValueException('The updates of the last verification could not be read');
    }
    return implode(', ', $named);
  }

}
