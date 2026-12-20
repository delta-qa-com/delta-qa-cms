<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Exception;

/**
 * Delta-QA refused the request, or failed it, and said why by an error code. Each code has its own subclass
 * ({@see ErrorCode}); the ticket is what the support asks for.
 */
abstract class ApiException extends DeltaQaException
{
    /**
     * @param string               $errorCode     the code of the answer, as Delta-QA wrote it
     * @param string               $serverMessage what the code means, in a sentence
     * @param array<string, mixed> $params        what the refusal names: a field (`field`), an address (`url`)…
     * @param int|null             $retryAfter    the seconds `Retry-After` asks to wait, when the answer has one
     */
    final public function __construct(
        public readonly int $status,
        public readonly string $errorCode,
        public readonly string $serverMessage,
        public readonly array $params,
        public readonly string $ticket,
        public readonly ?int $retryAfter = null,
    ) {
        parent::__construct(sprintf(
            'Delta-QA answered %d %s: %s (ticket %s)',
            $status,
            $errorCode,
            $serverMessage,
            $ticket,
        ));
    }

    /**
     * @param array<string, mixed> $params
     */
    public static function of(
        int $status,
        string $errorCode,
        string $serverMessage,
        array $params,
        string $ticket,
        ?int $retryAfter,
    ): self {
        $known = ErrorCode::tryFrom($errorCode);
        $class = $known === null ? UnknownApiErrorException::class : $known->exceptionClass();

        return new $class($status, $errorCode, $serverMessage, $params, $ticket, $retryAfter);
    }
}
