<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Exception;

/**
 * The browser came back to the site with an answer that is not the one of the authorization this site
 * started: another `state`, another issuer, no code. Nothing is exchanged.
 */
final class AuthorizationResponseException extends DeltaQaException
{
}
