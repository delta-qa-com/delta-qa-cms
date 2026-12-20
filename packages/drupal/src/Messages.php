<?php

declare(strict_types=1);

namespace Drupal\delta_qa;

use DeltaQa\Cms\Core\Exception\ApiException;
use DeltaQa\Cms\Core\Exception\AuthorizationResponseException;
use DeltaQa\Cms\Core\Exception\DeltaQaException;
use DeltaQa\Cms\Core\Exception\NotConnectedException;
use DeltaQa\Cms\Core\Exception\OAuthErrorException;
use DeltaQa\Cms\Core\Exception\SiteNotFoundException;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\delta_qa\Exception\NoAuthorizationUnderWayException;
use Drupal\delta_qa\Exception\ReturnAddressRefusedException;
use Drupal\delta_qa\Exception\SiteNotLinkedException;
use Drupal\delta_qa\Exception\TimezoneNotSetException;
use Drupal\delta_qa\Exception\UnreadableSecretException;

/**
 * What the admin says of a failure, in the language of the person.
 *
 * Never a token, never the text of an exception other than the sentence
 * Delta-QA wrote for the person and the ticket to quote.
 */
final class Messages {

  use StringTranslationTrait;

  /**
   * The sentence that says a failure of the connection or of a call.
   *
   * @throws \Throwable
   *   The failure itself, when it is none the module knows: it is not hidden
   *   behind a sentence.
   */
  public function of(\Throwable $failure): TranslatableMarkup {
    return match (TRUE) {
      $failure instanceof OAuthErrorException && $failure->error === 'access_denied'
        => $this->t('The connection was cancelled. Nothing was linked.'),
      $failure instanceof OAuthErrorException
        => $this->t('Delta-QA refused the connection (@error). Connect again.', ['@error' => $failure->error]),
      $failure instanceof AuthorizationResponseException, $failure instanceof NoAuthorizationUnderWayException
        => $this->t('The connection window came back too late, or twice. Connect again.'),
      $failure instanceof ReturnAddressRefusedException => $this->refusal(),
      $failure instanceof TimezoneNotSetException
        => $this->t('This site has no default time zone: choose one in Regional settings, then connect again.'),
      $failure instanceof UnreadableSecretException, $failure instanceof NotConnectedException
        => $this->t('The connection to Delta-QA can no longer be read: the hash_salt of settings.php changed. Connect again.'),
      $failure instanceof SiteNotFoundException => $this->unlinked(),
      $failure instanceof SiteNotLinkedException
        => $this->t('This site is not linked to Delta-QA: connect to Delta-QA first.'),
      $failure instanceof ApiException
        => $this->t('Delta-QA refused: @reason Ticket to quote to the support: @ticket', [
          '@reason' => $failure->serverMessage,
          '@ticket' => $failure->ticket,
        ]),
      $failure instanceof DeltaQaException
        => $this->t('Delta-QA could not be reached. Try again in a moment.'),
      default => throw $failure,
    };
  }

  /**
   * What the admin says when the site is not served in https.
   */
  public function refusal(): TranslatableMarkup {
    return $this->t('Delta-QA connects only from a site in https.');
  }

  /**
   * What the admin says when Delta-QA no longer holds the site.
   */
  public function unlinked(): TranslatableMarkup {
    return $this->t('This site is no longer linked to Delta-QA: it was deleted there. Connect to Delta-QA to link it again.');
  }

}
