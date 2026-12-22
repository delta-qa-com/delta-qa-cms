<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Exception;

use DeltaQa\Cms\Core\Failure\FailureKind;

/**
 * Delta-QA refused the request, or failed it, and said why by an error code.
 *
 * Each code has its own subclass. The ticket is what the support asks for.
 *
 * @see \DeltaQa\Cms\Core\Exception\ErrorCode
 */
abstract class ApiException extends DeltaQaException {

  /**
   * Holds what Delta-QA answered.
   *
   * @param int $status
   *   The HTTP status of the answer.
   * @param string $errorCode
   *   The code of the answer, as Delta-QA wrote it.
   * @param string $serverMessage
   *   What the code means, in a sentence.
   * @param array<string, mixed> $params
   *   What the refusal names: a field, an address...
   * @param string $ticket
   *   What the support asks for.
   * @param int|null $retryAfter
   *   The seconds the answer asks to wait, when it says so.
   */
  final public function __construct(
    public readonly int $status,
    public readonly string $errorCode,
    public readonly string $serverMessage,
    public readonly array $params,
    public readonly string $ticket,
    public readonly ?int $retryAfter = NULL,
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
   * {@inheritdoc}
   *
   * A code this version of the core does not know is judged by its status.
   */
  final public function kind(): FailureKind {
    if ($this->status >= 500 || $this->status === 429) {
      return FailureKind::Passing;
    }
    $known = ErrorCode::tryFrom($this->errorCode);
    if ($known !== NULL) {
      return $known->kind();
    }

    return $this->status === 401 || $this->status === 403 ? FailureKind::AccessRefused : FailureKind::Refused;
  }

  /**
   * Returns the exception of an error code.
   *
   * @param int $status
   *   The HTTP status of the answer.
   * @param string $errorCode
   *   The code of the answer, as Delta-QA wrote it.
   * @param string $serverMessage
   *   What the code means, in a sentence.
   * @param array<string, mixed> $params
   *   What the refusal names: a field, an address...
   * @param string $ticket
   *   What the support asks for.
   * @param int|null $retryAfter
   *   The seconds the answer asks to wait, when it says so.
   *
   * @return self
   *   An exception of the subclass of the code.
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
    $class = $known === NULL ? UnknownApiErrorException::class : $known->exceptionClass();

    return new $class($status, $errorCode, $serverMessage, $params, $ticket, $retryAfter);
  }

}
