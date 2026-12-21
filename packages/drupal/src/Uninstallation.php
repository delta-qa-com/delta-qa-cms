<?php

declare(strict_types=1);

namespace Drupal\delta_qa;

use Drupal\delta_qa\CmsCore\Exception\ApiException;
use Drupal\delta_qa\CmsCore\Exception\DeltaQaException;
use Drupal\delta_qa\CmsCore\OAuth\OAuthClient;
use Drupal\delta_qa\CmsCore\SystemClock;
use Drupal\delta_qa\CmsCore\Endpoint;
use Drupal\delta_qa\CmsCore\Http\HttpTransport;
use Drupal\Core\Cache\CacheTagsInvalidatorInterface;
use Drupal\Core\Queue\QueueFactory;
use Drupal\Core\State\StateInterface;
use Drupal\delta_qa\Exception\UnreadableSecretException;
use Psr\Log\LoggerInterface;

/**
 * The uninstallation of the module: withdraws the access of this site.
 *
 * Then deletes what the module keeps. Drupal gives an uninstallation no way to
 * be cancelled by a module: a failure that stopped it would leave the module
 * in place, and the person unable to uninstall it while Delta-QA cannot be
 * reached. So a withdrawal that fails never stops it: it is said in the log of
 * the site, with the ticket to quote and that the access is withdrawn in
 * Delta-QA, and the state is deleted all the same, the tokens with it. A
 * failure the module does not know stops the uninstallation, after the state
 * is deleted.
 */
final class Uninstallation {

  /**
   * Every key of the state the module keeps.
   */
  private const KEYS = [
    StateConnectionStore::KEY,
    Linking::CLIENT_KEY,
    Linking::SITE_KEY,
    Linking::UNLINKED_KEY,
    UpdateDelivery::FAILURE_KEY,
    UpdateWatch::VERSIONS_KEY,
    UpdateWatch::AUTOMATIC_KEY,
    PendingJudgement::KEY,
    PendingJudgement::READ_KEY,
  ];

  public function __construct(
    private readonly StateConnectionStore $store,
    private readonly Endpoint $endpoint,
    private readonly HttpTransport $transport,
    private readonly StateInterface $state,
    private readonly QueueFactory $queues,
    private readonly LoggerInterface $logger,
    private readonly CacheTagsInvalidatorInterface $tags,
  ) {
  }

  /**
   * Withdraws the access, then deletes the state.
   */
  public function run(): void {
    try {
      $this->withdraw();
    }
    finally {
      $this->state->deleteMultiple(self::KEYS);
      $this->queues->get(UpdateDelivery::QUEUE)->deleteQueue();
      $this->tags->invalidateTags([PendingJudgement::CACHE_TAG]);
    }
  }

  /**
   * Revokes the connection at Delta-QA.
   */
  private function withdraw(): void {
    try {
      $connection = $this->store->load();
      if ($connection !== NULL) {
        (new OAuthClient($this->endpoint, $this->transport, new SystemClock()))->revoke($connection);
      }
    }
    catch (DeltaQaException | UnreadableSecretException $failure) {
      $this->logger->error('The module is uninstalled, but the access of this site could not be withdrawn at Delta-QA (@failure@ticket). Withdraw it in Delta-QA.', [
        '@failure' => (new \ReflectionClass($failure))->getShortName(),
        '@ticket' => $failure instanceof ApiException ? ', ticket ' . $failure->ticket : '',
      ]);
    }
  }

}
