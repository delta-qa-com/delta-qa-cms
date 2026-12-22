<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Model;

/**
 * A piece of software an update moved, and its versions before and after.
 *
 * A name or a version longer than Delta-QA keeps is sent cut.
 */
final class UpdateItem {

  /**
   * The longest name Delta-QA keeps.
   */
  public const MAX_NAME = 100;

  /**
   * The longest version Delta-QA keeps.
   */
  public const MAX_VERSION = 40;

  /**
   * Constructs a new UpdateItem object.
   *
   * @param string $name
   *   The name of the software.
   * @param string $from
   *   Its version before the update.
   * @param string $to
   *   Its version after the update.
   *
   * @throws \InvalidArgumentException
   *   When one of them is blank: an update names what moved, from a version to
   *   another.
   */
  public function __construct(
    public readonly string $name,
    public readonly string $from,
    public readonly string $to,
  ) {
    if (trim($name) === '' || trim($from) === '' || trim($to) === '') {
      throw new \InvalidArgumentException(sprintf('An update names what moved and its two versions: "%s", "%s", "%s" given', $name, $from, $to));
    }
  }

  /**
   * Names the item as Delta-QA does: "WooCommerce 9.4 → 9.5".
   */
  public function named(): string {
    $sent = $this->toJson();

    return $sent['name'] . ' ' . $sent['from'] . ' → ' . $sent['to'];
  }

  /**
   * Returns the item as Delta-QA receives it.
   *
   * @return array{name: string, from: string, to: string}
   *   Its fields, by name.
   */
  public function toJson(): array {
    return [
      'name' => Text::atMost($this->name, self::MAX_NAME),
      'from' => Text::atMost($this->from, self::MAX_VERSION),
      'to' => Text::atMost($this->to, self::MAX_VERSION),
    ];
  }

}
