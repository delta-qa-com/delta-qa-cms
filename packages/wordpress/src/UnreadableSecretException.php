<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress;

/**
 * A value is not one the plugin sealed, or cannot be opened: the secret keys of `wp-config.php` changed since.
 */
final class UnreadableSecretException extends \RuntimeException
{
}
