<?php

declare(strict_types=1);

namespace Drupal\delta_qa\Plugin\QueueWorker;

use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Queue\Attribute\QueueWorker;
use Drupal\Core\Queue\QueueWorkerBase;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\delta_qa\UpdateDelivery;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Says a finished update to Delta-QA, from cron.
 */
#[QueueWorker(
  id: UpdateDelivery::QUEUE,
  title: new TranslatableMarkup('Delta-QA: the finished updates'),
  cron: ['time' => 60],
)]
final class UpdateSender extends QueueWorkerBase implements ContainerFactoryPluginInterface {

  /**
   * Constructs the worker.
   *
   * @param array<string, mixed> $configuration
   *   The configuration of the plugin.
   * @param string $plugin_id
   *   Its identifier.
   * @param mixed $plugin_definition
   *   Its definition.
   * @param \Drupal\delta_qa\UpdateDelivery $delivery
   *   The delivery of the updates.
   */
  public function __construct(array $configuration, $plugin_id, $plugin_definition, protected UpdateDelivery $delivery) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * Creates the worker from the container.
   *
   * @param \Symfony\Component\DependencyInjection\ContainerInterface $container
   *   The container.
   * @param array<string, mixed> $configuration
   *   The configuration of the plugin.
   * @param string $plugin_id
   *   Its identifier.
   * @param mixed $plugin_definition
   *   Its definition.
   *
   * @return self
   *   The worker.
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): self {
    return new self($configuration, $plugin_id, $plugin_definition, $container->get('delta_qa.update_delivery'));
  }

  /**
   * {@inheritdoc}
   */
  public function processItem($data): void {
    if (!is_array($data)) {
      throw new \UnexpectedValueException('An item of the queue of Delta-QA is not an update');
    }
    $this->delivery->send($data);
  }

}
