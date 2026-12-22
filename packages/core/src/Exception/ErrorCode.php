<?php

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Exception;

use DeltaQa\Cms\Core\Failure\FailureKind;

/**
 * The error codes of the API, each answered by its own exception.
 *
 * The API may add a code: one this list does not know yet is answered by
 * \DeltaQa\Cms\Core\Exception\UnknownApiErrorException.
 */
enum ErrorCode: string {

  case AuthRequired = 'AUTH_REQUIRED';
  case TokenExpired = 'TOKEN_EXPIRED';
  case InvalidToken = 'INVALID_TOKEN';
  case ApiKeyInvalid = 'API_KEY_INVALID';
  case WorkspaceTokenRequired = 'WORKSPACE_TOKEN_REQUIRED';
  case OriginForbidden = 'ORIGIN_FORBIDDEN';
  case WorkspaceForbidden = 'WORKSPACE_FORBIDDEN';
  case InsufficientRole = 'INSUFFICIENT_ROLE';
  case WorkspaceNotFound = 'WORKSPACE_NOT_FOUND';
  case NotFound = 'NOT_FOUND';
  case MethodNotAllowed = 'METHOD_NOT_ALLOWED';
  case UnsupportedMediaType = 'UNSUPPORTED_MEDIA_TYPE';
  case ValidationError = 'VALIDATION_ERROR';
  case ServerStarting = 'SERVER_STARTING';
  case InternalError = 'INTERNAL_ERROR';
  case LengthRequired = 'LENGTH_REQUIRED';
  case RequestTooLarge = 'REQUEST_TOO_LARGE';
  case PlanLimitReached = 'PLAN_LIMIT_REACHED';
  case SiteNotFound = 'SITE_NOT_FOUND';
  case SiteAddressPrivate = 'SITE_ADDRESS_PRIVATE';
  case SitePageListedTwice = 'SITE_PAGE_LISTED_TWICE';
  case SiteWithoutPage = 'SITE_WITHOUT_PAGE';
  case SiteVerificationBusy = 'SITE_VERIFICATION_BUSY';
  case SitePhotoNotFound = 'SITE_PHOTO_NOT_FOUND';
  case SiteNotActive = 'SITE_NOT_ACTIVE';

  /**
   * Returns the exception that answers this code.
   *
   * @return class-string<\DeltaQa\Cms\Core\Exception\ApiException>
   *   The name of its class.
   */
  public function exceptionClass(): string {
    return match ($this) {
      self::AuthRequired => AuthRequiredException::class,
      self::TokenExpired => TokenExpiredException::class,
      self::InvalidToken => InvalidTokenException::class,
      self::ApiKeyInvalid => ApiKeyInvalidException::class,
      self::WorkspaceTokenRequired => WorkspaceTokenRequiredException::class,
      self::OriginForbidden => OriginForbiddenException::class,
      self::WorkspaceForbidden => WorkspaceForbiddenException::class,
      self::InsufficientRole => InsufficientRoleException::class,
      self::WorkspaceNotFound => WorkspaceNotFoundException::class,
      self::NotFound => NotFoundException::class,
      self::MethodNotAllowed => MethodNotAllowedException::class,
      self::UnsupportedMediaType => UnsupportedMediaTypeException::class,
      self::ValidationError => ValidationErrorException::class,
      self::ServerStarting => ServerStartingException::class,
      self::InternalError => InternalErrorException::class,
      self::LengthRequired => LengthRequiredException::class,
      self::RequestTooLarge => RequestTooLargeException::class,
      self::PlanLimitReached => PlanLimitReachedException::class,
      self::SiteNotFound => SiteNotFoundException::class,
      self::SiteAddressPrivate => SiteAddressPrivateException::class,
      self::SitePageListedTwice => SitePageListedTwiceException::class,
      self::SiteWithoutPage => SiteWithoutPageException::class,
      self::SiteVerificationBusy => SiteVerificationBusyException::class,
      self::SitePhotoNotFound => SitePhotoNotFoundException::class,
      self::SiteNotActive => SiteNotActiveException::class,
    };
  }

  /**
   * Returns what a refusal with this code asks for.
   */
  public function kind(): FailureKind {
    return match ($this) {
      self::ServerStarting, self::InternalError, self::SiteVerificationBusy => FailureKind::Passing,
      self::SiteNotFound => FailureKind::Unlinked,
      self::AuthRequired, self::TokenExpired, self::InvalidToken, self::ApiKeyInvalid, self::WorkspaceTokenRequired,
      self::WorkspaceForbidden, self::InsufficientRole, self::WorkspaceNotFound => FailureKind::AccessRefused,
      self::OriginForbidden, self::NotFound, self::MethodNotAllowed, self::UnsupportedMediaType,
      self::ValidationError, self::LengthRequired, self::RequestTooLarge, self::PlanLimitReached,
      self::SiteAddressPrivate, self::SitePageListedTwice, self::SiteWithoutPage, self::SitePhotoNotFound,
      self::SiteNotActive => FailureKind::Refused,
    };
  }

}
