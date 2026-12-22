<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Model;

use DeltaQa\Cms\Core\Json\JsonObject;

/**
 * The three boxes of a site: which updates launch a check by themselves.
 *
 * Delta-QA keeps them and decides. The extension only says that an update
 * finished.
 */
final class AutoVerify {

  public function __construct(
    public readonly bool $core,
    public readonly bool $extensions,
    public readonly bool $theme,
  ) {
  }

  /**
   * Reads the boxes Delta-QA answered.
   *
   * @internal
   */
  public static function fromJson(JsonObject $json): self {
    return new self($json->bool('core'), $json->bool('extensions'), $json->bool('theme'));
  }

  /**
   * Returns the boxes as Delta-QA receives them.
   *
   * @return array{core: bool, extensions: bool, theme: bool}
   *   The boxes, by name.
   */
  public function toJson(): array {
    return ['core' => $this->core, 'extensions' => $this->extensions, 'theme' => $this->theme];
  }

  /**
   * Whether an update of this kind launches a check.
   */
  public function launches(UpdateKind $kind): bool {
    return match ($kind) {
      UpdateKind::Core => $this->core,
      UpdateKind::Extension => $this->extensions,
      UpdateKind::Theme => $this->theme,
    };
  }

}
