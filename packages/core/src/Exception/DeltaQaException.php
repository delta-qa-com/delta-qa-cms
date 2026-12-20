<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Exception;

/**
 * Every failure the core raises. Its message never holds a token, a key or a PKCE verifier.
 */
abstract class DeltaQaException extends \RuntimeException
{
}
