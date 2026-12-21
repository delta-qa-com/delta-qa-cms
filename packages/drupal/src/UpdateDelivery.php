<?php

declare(strict_types=1);

namespace Drupal\delta_qa;

use Drupal\delta_qa\CmsCore\Exception\ApiException;
use Drupal\delta_qa\CmsCore\Exception\DeltaQaException;
use Drupal\delta_qa\CmsCore\Exception\SiteNotFoundException;
use Drupal\delta_qa\CmsCore\Exception\SiteVerificationBusyException;
use Drupal\delta_qa\CmsCore\Model\Update;
use Drupal\delta_qa\CmsCore\Model\UpdateItem;
use Drupal\delta_qa\CmsCore\Model\UpdateKind;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Queue\DelayedRequeueException;
use Drupal\Core\Queue\QueueFactory;
use Drupal\Core\State\StateInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\delta_qa\Exception\SiteNotLinkedException;
use Drupal\delta_qa\Exception\UnreadableSecretException;
use Psr\Log\LoggerInterface;

/**
 * Says each finished update to Delta-QA, from the queue: never during a page.
 *
 * The method plan() puts one item in the queue per call: an update of more
 * than twenty pieces of software is said in parts, which the verification
 * still waiting its turn takes together. Cron sends them (send()). While a
 * verification visits the pages, Delta-QA refuses the update: the item comes
 * back RETRY_SECONDS later, for GIVE_UP_SECONDS at most. A call given up is
 * said in the log of the site, never a token, and on the page of the module,
 * until a call goes through or the person verifies the site.
 */
final class UpdateDelivery {

  use StringTranslationTrait;

  public const QUEUE = 'delta_qa_update';

  /**
   * How long a refused call waits: a verification of a site lasts minutes.
   */
  public const RETRY_SECONDS = 300;

  /**
   * How long a part may wait for the verification under way to end.
   */
  public const GIVE_UP_SECONDS = 7200;

  /**
   * The latest update not said to Delta-QA: what the page of the module shows.
   */
  public const FAILURE_KEY = 'delta_qa.update_failure';

  public function __construct(
    private readonly QueueFactory $queues,
    private readonly Linking $linking,
    private readonly StateInterface $state,
    private readonly LoggerInterface $logger,
    private readonly TimeInterface $time,
    private readonly Messages $messages,
  ) {
  }

  /**
   * Plans the calls that say what moved, sent by the next cron.
   *
   * Nothing is planned when the site is not linked.
   *
   * @param \Drupal\delta_qa\CmsCore\Model\UpdateKind $kind
   *   What the update moved.
   * @param bool $automatic
   *   Whether Drupal made it by itself.
   * @param list<\Drupal\delta_qa\CmsCore\Model\UpdateItem> $items
   *   What moved, each from its version to the next.
   */
  public function plan(UpdateKind $kind, bool $automatic, array $items): void {
    if ($this->linking->linkedSite() === NULL) {
      return;
    }
    $queue = $this->queues->get(self::QUEUE, TRUE);
    foreach (Update::inParts($kind, $automatic, $items) as $part) {
      if ($queue->createItem(['update' => $part->toJson(), 'since' => $this->time->getCurrentTime()]) === FALSE) {
        $this->fail(self::named($part), (string) $this->t('Drupal could not schedule the message that tells Delta-QA about this update.'), new \RuntimeException('The queue refused the item'));
      }
    }
  }

  /**
   * Says one part of an update to Delta-QA: the work of an item of the queue.
   *
   * @param array<array-key, mixed> $item
   *   The part, as plan() put it in the queue.
   *
   * @throws \Drupal\Core\Queue\DelayedRequeueException
   *   While a verification visits the pages: the item comes back later.
   */
  public function send(array $item): void {
    $since = $item['since'] ?? NULL;
    if (!is_array($item['update'] ?? NULL) || !is_int($since)) {
      throw new \UnexpectedValueException('An item of the queue of Delta-QA has an update and the moment it was planned');
    }
    $part = Update::fromJson($item['update']);
    try {
      $this->linking->updateFinished($part);
      $this->state->delete(self::FAILURE_KEY);
    }
    catch (SiteVerificationBusyException $busy) {
      if ($this->time->getCurrentTime() - $since < self::GIVE_UP_SECONDS) {
        throw new DelayedRequeueException(self::RETRY_SECONDS, 'A verification of the site is visiting its pages', 0, $busy);
      }
      $this->fail(self::named($part), (string) $this->t('An earlier check of this site was still running two hours later, so this update could not be added to it.'), $busy);
    }
    catch (SiteNotFoundException | SiteNotLinkedException $unlinked) {
      // The page of the module says the site is no longer linked; nothing more
      // leaves for it.
      $this->logger->warning('The update @update was not said to Delta-QA: this site is no longer linked (@failure).', [
        '@update' => self::named($part),
        '@failure' => (new \ReflectionClass($unlinked))->getShortName(),
      ]);
    }
    catch (DeltaQaException | UnreadableSecretException $failure) {
      $this->fail(self::named($part), (string) $this->messages->of($failure), $failure);
    }
  }

  /**
   * Says, on the page of the module and in the log, what was not said.
   *
   * @param string $what
   *   What moved, as a verification names it.
   * @param string $reason
   *   Why it was not said, in a sentence.
   * @param \Throwable $cause
   *   The failure.
   */
  public function fail(string $what, string $reason, \Throwable $cause): void {
    $this->state->set(self::FAILURE_KEY, ['update' => $what, 'reason' => $reason]);
    $this->logger->error('The update @update was not said to Delta-QA (@failure@ticket); no verification follows it.', [
      '@update' => $what,
      '@failure' => (new \ReflectionClass($cause))->getShortName(),
      '@ticket' => $cause instanceof ApiException ? ', ' . $cause->errorCode . ', ticket ' . $cause->ticket : '',
    ]);
  }

  /**
   * The latest update not said to Delta-QA.
   *
   * @return array{update: string, reason: string}|null
   *   What moved and why it was not said, null when none.
   */
  public function failure(): ?array {
    $failure = $this->state->get(self::FAILURE_KEY);
    if (!is_array($failure) || !is_string($failure['update'] ?? NULL) || !is_string($failure['reason'] ?? NULL)) {
      return NULL;
    }
    return ['update' => $failure['update'], 'reason' => $failure['reason']];
  }

  /**
   * The verification of the site covers what was not said.
   */
  public function forgetFailure(): void {
    $this->state->delete(self::FAILURE_KEY);
  }

  /**
   * What a part moved, as a verification names it.
   *
   * @return string
   *   For instance « Token 8.x-1.17 → 8.x-1.18, Pathauto 8.x-1.12 → 8.x-1.13 ».
   */
  private static function named(Update $part): string {
    return implode(', ', array_map(
      static fn (UpdateItem $item): string => $item->name . ' ' . $item->from . ' → ' . $item->to,
      $part->items,
    ));
  }

}
