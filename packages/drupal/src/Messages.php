<?php

declare(strict_types=1);

namespace Drupal\delta_qa;

use Drupal\delta_qa\CmsCore\Exception\ApiException;
use Drupal\delta_qa\CmsCore\Exception\AuthorizationResponseException;
use Drupal\delta_qa\CmsCore\Exception\DeltaQaException;
use Drupal\delta_qa\CmsCore\Exception\NotConnectedException;
use Drupal\delta_qa\CmsCore\Exception\OAuthErrorException;
use Drupal\delta_qa\CmsCore\Exception\SiteNotFoundException;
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
        => $this->t('You cancelled the connection: nothing changed. Choose "Connect to Delta-QA" when you are ready.'),
      $failure instanceof OAuthErrorException
        => $this->t('The connection did not go through (@error). Choose "Connect to Delta-QA" again. If it fails again, write to support@delta-qa.com with this code.', ['@error' => $failure->error]),
      $failure instanceof AuthorizationResponseException, $failure instanceof NoAuthorizationUnderWayException
        => $this->t('The connection took too long, or was opened twice. Choose "Connect to Delta-QA" again, and finish in the window within 15 minutes.'),
      $failure instanceof ReturnAddressRefusedException => $this->refusal(),
      $failure instanceof TimezoneNotSetException
        => $this->t('Delta-QA needs the time zone of this site. In Configuration > Regional settings, choose a default time zone, save, then choose "Connect to Delta-QA" again.'),
      $failure instanceof UnreadableSecretException, $failure instanceof NotConnectedException
        => $this->t('This site needs to connect to Delta-QA again. This happens when the secret key of the site (hash_salt in settings.php) changes, for example after a move to another server. Choose "Connect to Delta-QA".'),
      $failure instanceof SiteNotFoundException => $this->unlinked(),
      $failure instanceof SiteNotLinkedException
        => $this->t('This site is not connected to Delta-QA yet. Choose "Connect to Delta-QA" first.'),
      $failure instanceof ApiException
        => $this->t('Delta-QA: @reason If you need help, write to support@delta-qa.com with this reference: @ticket', [
          '@reason' => $failure->serverMessage,
          '@ticket' => $failure->ticket,
        ]),
      $failure instanceof DeltaQaException
        => $this->t('Delta-QA could not be reached. Your site is not affected: try again in a few minutes.'),
      default => throw $failure,
    };
  }

  /**
   * What the admin says when the site is not served in https.
   */
  public function refusal(): TranslatableMarkup {
    return $this->t('Delta-QA can connect a site only when its admin opens in HTTPS, at an address that starts with https://. Ask your host to turn on HTTPS, then come back to this page.');
  }

  /**
   * What the admin says when Delta-QA no longer holds the site.
   */
  public function unlinked(): TranslatableMarkup {
    return $this->t('This site was removed from Delta-QA, so it is no longer checked. Choose "Connect to Delta-QA" to add it back.');
  }

}
