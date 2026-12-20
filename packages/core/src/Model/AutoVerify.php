<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Model;

use DeltaQa\Cms\Core\Json\JsonObject;

/**
 * The three boxes of a site: which updates launch a verification by themselves. Delta-QA keeps them and
 * decides; the extension only says an update finished.
 */
final class AutoVerify
{
    public function __construct(
        public readonly bool $core,
        public readonly bool $extensions,
        public readonly bool $theme,
    ) {
    }

    /**
     * @internal
     */
    public static function fromJson(JsonObject $json): self
    {
        return new self($json->bool('core'), $json->bool('extensions'), $json->bool('theme'));
    }

    /**
     * @return array{core: bool, extensions: bool, theme: bool}
     */
    public function toJson(): array
    {
        return ['core' => $this->core, 'extensions' => $this->extensions, 'theme' => $this->theme];
    }

    /**
     * @return bool whether an update of this kind launches a verification
     */
    public function launches(UpdateKind $kind): bool
    {
        return match ($kind) {
            UpdateKind::Core => $this->core,
            UpdateKind::Extension => $this->extensions,
            UpdateKind::Theme => $this->theme,
        };
    }
}
