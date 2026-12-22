<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress;

use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Exception\DeltaQaException;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Extension;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\OAuth\PendingAuthorization;

/**
 * The window where a person connects the site: what it needs to come back is kept for this person only, sealed, and
 * read once.
 */
final class ConnectionWindow
{
    /** How long the window may stay open. */
    private const OPEN_SECONDS = 900;

    private const TRANSIENT = 'delta_qa_pending_';

    /**
     * @param \Closure(): Extension $extension
     */
    public function __construct(private readonly \Closure $extension)
    {
    }

    /**
     * @return string the address the window opens, at Delta-QA
     *
     * @throws ReturnAddressRefusedException when the admin cannot receive the return ({@see ReturnAddressPolicy})
     * @throws DeltaQaException
     */
    public function open(int $userId): string
    {
        $return = AdminPage::address();
        if (!ReturnAddressPolicy::accepts($return)) {
            throw new ReturnAddressRefusedException(esc_html('The admin of this site is not served in https: ' . $return));
        }
        $pending = ($this->extension)()->linking->authorize($return);
        set_transient(self::TRANSIENT . $userId, SecretBox::seal($pending->toArray()), self::OPEN_SECONDS);

        return $pending->authorizationUrl;
    }

    /**
     * @param array<string, string> $query the query of the return address
     *
     * @return DeltaQaException|null why the first check could not start, the site being connected all the same
     *
     * @throws NoAuthorizationUnderWayException when this person opened no window, or too long ago
     * @throws DeltaQaException                 when the site is not connected
     */
    public function comeBack(int $userId, #[\SensitiveParameter] array $query): ?DeltaQaException
    {
        $sealed = get_transient(self::TRANSIENT . $userId);
        delete_transient(self::TRANSIENT . $userId);
        try {
            $pending = PendingAuthorization::fromArray(SecretBox::open($sealed));
        } catch (UnreadableSecretException | \InvalidArgumentException $none) {
            throw new NoAuthorizationUnderWayException(esc_html('No connection under way for user ' . $userId), 0, $none); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- a cause, not a text.
        }

        return ($this->extension)()->linking->connect($pending, $query);
    }
}
