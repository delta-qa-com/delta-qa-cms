<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Exception;

/**
 * Delta-QA answered an error code this version of the core does not know.
 *
 * The API adds codes without a new version of its contract. The property
 * errorCode of the exception names it.
 */
final class UnknownApiErrorException extends ApiException {
}
