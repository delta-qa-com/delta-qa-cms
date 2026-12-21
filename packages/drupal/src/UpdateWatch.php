<?php

declare(strict_types=1);

namespace Drupal\delta_qa;

use Drupal\delta_qa\CmsCore\Model\UpdateItem;
use Drupal\delta_qa\CmsCore\Model\UpdateKind;
use Drupal\Core\State\StateInterface;

/**
 * Watches the updates of this site: Drupal, its modules, its themes.
 *
 * An update is seen by its versions: check() compares the versions the files
 * say now with those it noted last, keeps the new ones, and hands what moved
 * to the delivery, which says it from cron. It runs at each cron, which sees
 * an update made by Composer on the command line, and after each page of the
 * admin, which sees an update made in the admin. Every update is said,
 * whatever the boxes: Delta-QA keeps them and decides.
 *
 * An update is automatic when Automatic Updates made it by itself, from cron
 * or from its command: the module notes it as it is applied, and the next
 * change of versions is said as automatic.
 */
final class UpdateWatch {

  public const VERSIONS_KEY = 'delta_qa.versions';

  public const AUTOMATIC_KEY = 'delta_qa.automatic_update';

  public function __construct(
    private readonly SoftwareInventoryInterface $software,
    private readonly StateInterface $state,
    private readonly UpdateDelivery $delivery,
  ) {
  }

  /**
   * Notes the versions as they are, without saying anything.
   */
  public function snapshot(): void {
    $this->state->set(self::VERSIONS_KEY, $this->software->current());
  }

  /**
   * Automatic Updates applied an update by itself.
   */
  public function automaticUpdateApplied(): void {
    $this->state->set(self::AUTOMATIC_KEY, TRUE);
  }

  /**
   * Compares the versions with those noted last, and says what moved.
   */
  public function check(): void {
    $now = $this->software->current();
    $before = $this->state->get(self::VERSIONS_KEY);
    if ($before === $now) {
      return;
    }
    $this->state->set(self::VERSIONS_KEY, $now);
    if (!is_array($before)) {
      return;
    }
    $moved = [];
    foreach (['core' => UpdateKind::Core, 'module' => UpdateKind::Extension, 'theme' => UpdateKind::Theme] as $type => $kind) {
      $items = self::moved(is_array($before[$type] ?? NULL) ? $before[$type] : [], $now[$type]);
      if ($items !== []) {
        $moved[] = [$kind, $items];
      }
    }
    if ($moved === []) {
      return;
    }
    $automatic = $this->state->get(self::AUTOMATIC_KEY) === TRUE;
    $this->state->delete(self::AUTOMATIC_KEY);
    foreach ($moved as [$kind, $items]) {
      $this->delivery->plan($kind, $automatic, $items);
    }
  }

  /**
   * What changed version: a piece of software new or gone did not move.
   *
   * @param array<array-key, mixed> $before
   *   The versions noted last.
   * @param array<string, array{name: string, version: string}> $now
   *   The versions now.
   *
   * @return list<\Drupal\delta_qa\CmsCore\Model\UpdateItem>
   *   Each that changed version, in the order of their machine names.
   */
  private static function moved(array $before, array $now): array {
    $items = [];
    foreach ($now as $name => $software) {
      $was = $before[$name] ?? NULL;
      $from = is_array($was) ? ($was['version'] ?? NULL) : NULL;
      if (is_string($from) && $from !== $software['version']) {
        $items[] = new UpdateItem($software['name'], $from, $software['version']);
      }
    }
    return $items;
  }

}
