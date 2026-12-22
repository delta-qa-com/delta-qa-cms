<?php

declare(strict_types=1);

namespace Drupal\delta_qa;

use Drupal\Component\Render\FormattableMarkup;
use Drupal\Component\Render\MarkupInterface;
use Drupal\Component\Render\PlainTextOutput;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\delta_qa\CmsCore\Exception\AuthorizationResponseException;
use Drupal\delta_qa\CmsCore\Exception\ConnectionLostException;
use Drupal\delta_qa\CmsCore\Exception\DeltaQaException;
use Drupal\delta_qa\CmsCore\Exception\ErrorCode;
use Drupal\delta_qa\CmsCore\Exception\OAuthErrorException;
use Drupal\delta_qa\CmsCore\Exception\PlanLimitReachedException;
use Drupal\delta_qa\CmsCore\Exception\SiteNotFoundException;
use Drupal\delta_qa\CmsCore\Exception\SiteNotLinkedException;
use Drupal\delta_qa\CmsCore\Failure\Failure;
use Drupal\delta_qa\CmsCore\Failure\FailureKind;
use Drupal\delta_qa\CmsCore\Link\Judgement;
use Drupal\delta_qa\CmsCore\Link\SiteLink;
use Drupal\delta_qa\CmsCore\Link\Unlinked;
use Drupal\delta_qa\CmsCore\Updates\UntoldUpdates;
use Drupal\delta_qa\Exception\NoAuthorizationUnderWayException;
use Drupal\delta_qa\Exception\ReturnAddressRefusedException;
use Drupal\delta_qa\Exception\SiteInMaintenanceException;
use Drupal\delta_qa\Exception\TimezoneNotSetException;

/**
 * What the admin says of the site, in the language of the person who reads.
 *
 * Never a token, never the text of an exception, never a sentence Delta-QA
 * wrote: its codes are said here.
 */
final class Messages {

  use StringTranslationTrait;

  /**
   * How many names of software a sentence gives.
   */
  private const NAMED = 5;

  /**
   * Why what a person has just asked did not go through.
   *
   * @throws \Throwable
   *   The failure itself, when it is none the module knows: it is not hidden
   *   behind a sentence.
   */
  public function of(\Throwable $failure): MarkupInterface {
    return match (TRUE) {
      $failure instanceof NoAuthorizationUnderWayException, $failure instanceof AuthorizationResponseException
        => $this->t('The connection took too long, or was opened twice. Choose "Connect to Delta-QA" again, and finish in the window within 15 minutes.'),
      $failure instanceof ReturnAddressRefusedException => $this->refusal(),
      $failure instanceof SiteInMaintenanceException => $this->inMaintenance(),
      $failure instanceof TimezoneNotSetException
        => $this->t('Delta-QA needs the time zone of this site. In Configuration > Regional settings, choose a default time zone, save, then choose "Connect to Delta-QA" again.'),
      $failure instanceof ConnectionLostException => $this->lost($failure->reason),
      $failure instanceof SiteNotFoundException => $this->lost(Unlinked::Removed),
      $failure instanceof SiteNotLinkedException
        => $this->t('This site is not connected to Delta-QA yet. Choose "Connect to Delta-QA" first.'),
      $failure instanceof PlanLimitReachedException && ($failure->params['limit'] ?? NULL) === 'SCENARIOS'
        => $this->t('Your Delta-QA plan does not allow another site: each site counts as a journey. Move to a higher plan in Delta-QA, then choose "Connect to Delta-QA" again.'),
      $failure instanceof DeltaQaException && $failure->kind() === FailureKind::Passing
        => self::said($this->reason(Failure::of($failure)), $this->t('Your site is not affected: try again in a few minutes.')),
      $failure instanceof OAuthErrorException && $failure->error === 'access_denied'
        => $this->t('You cancelled the connection: nothing changed. Choose "Connect to Delta-QA" when you are ready.'),
      $failure instanceof OAuthErrorException
        => $this->t('The connection did not go through (@error). Choose "Connect to Delta-QA" again. If it fails again, write to support@delta-qa.com with this code.', ['@error' => $failure->error]),
      $failure instanceof DeltaQaException => $this->reason(Failure::of($failure)),
      default => throw $failure,
    };
  }

  /**
   * Why Delta-QA did not take a call, without what to do.
   *
   * The module may tell it again by itself.
   */
  public function reason(Failure $failure): TranslatableMarkup {
    $known = match ($failure->code) {
      ErrorCode::PlanLimitReached->value
        => $this->t("This month's checkpoints are used up: checks resume on the 1st of next month, or as soon as you move to a higher plan."),
      ErrorCode::SiteAddressPrivate->value => $this->privateAddress(),
      ErrorCode::SiteNotActive->value
        => $this->t('This site is suspended or archived in Delta-QA: reactivate or restore it there first.'),
      ErrorCode::SiteWithoutPage->value
        => $this->t('This site has no page to check: add one in Delta-QA first.'),
      ErrorCode::SiteVerificationBusy->value => $this->t('A check of this site is under way.'),
      default => NULL,
    };
    return match (TRUE) {
      $known !== NULL => $known,
      $failure->kind === FailureKind::AccessRefused
        => $this->t("Delta-QA refuses this site's connection: the person who connected it may have left the workspace, or lost their role in it."),
      $failure->code === NULL, $failure->code === ErrorCode::ServerStarting->value
        => $this->t('Delta-QA could not be reached.'),
      $failure->ticket === NULL
        => $this->t('Delta-QA answered with an error (@code).', ['@code' => $failure->code]),
      default
        => $this->t('Delta-QA answered with an error (@code). If you need help, write to support@delta-qa.com with this reference: @ticket.', [
          '@code' => $failure->code,
          '@ticket' => $failure->ticket,
        ]),
    };
  }

  /**
   * Why a site that was connected is not here, or no longer, and what to do.
   *
   * @return \Drupal\Component\Render\MarkupInterface|null
   *   NULL when it is connected, or never was.
   */
  public function unlinked(SiteLink $link): ?MarkupInterface {
    // Drupal does not know its own address: a copy of the site and another
    // address of the same one look alike from here.
    $elsewhere = $link->elsewhere();
    if ($elsewhere !== NULL) {
      return $this->t('Nothing is checked at this address: this site is connected to Delta-QA at @address. If both addresses open the same site, there is nothing to do here. If the site moved, or if this copy should be checked too, choose "Connect to Delta-QA".', ['@address' => $elsewhere->url]);
    }
    $reason = $link->unlinked();
    return $reason === NULL ? NULL : $this->lost($reason);
  }

  /**
   * Why Delta-QA, or this site, no longer opens the connection.
   */
  private function lost(Unlinked $reason): TranslatableMarkup {
    return match ($reason) {
      Unlinked::Removed
        => $this->t('This site was removed from Delta-QA, so it is no longer checked. Choose "Connect to Delta-QA" to add it back.'),
      Unlinked::Withdrawn
        => $this->t('Delta-QA no longer accepts this site\'s connection, so this site is no longer checked. This happens when its access is withdrawn in Delta-QA, or when a backup of the site is restored. Choose "Connect to Delta-QA" to check it again.'),
      Unlinked::KeysChanged
        => $this->t('This site needs to connect to Delta-QA again: its connection is locked with the secret key of the site (hash_salt in settings.php), and this key changed. Hosts change it, for example, when they move a site. Choose "Connect to Delta-QA".'),
      Unlinked::AddressChanged => throw new \LogicException('A copy of the site has lost nothing: it is connected elsewhere'),
    };
  }

  /**
   * The check that waits for the judgement of a person, and what it found.
   *
   * @return \Drupal\Component\Render\MarkupInterface
   *   For instance "Delta-QA: a page changed after Token 8.x-1.18. …"
   */
  public function judgement(Judgement $judgement): MarkupInterface {
    $pages = $judgement->pages;
    if ($judgement->names === []) {
      $changed = $pages === 1
        ? $this->t('Delta-QA: a page changed at the latest check.')
        : $this->formatPlural($pages, 'Delta-QA: 1 page changed at the latest check.', 'Delta-QA: @count pages changed at the latest check.');
    }
    else {
      $updates = ['@updates' => $this->named($judgement->names, $judgement->more)];
      $changed = $pages === 1
        ? $this->t('Delta-QA: a page changed after @updates.', $updates)
        : $this->formatPlural($pages, 'Delta-QA: 1 page changed after @updates.', 'Delta-QA: @count pages changed after @updates.', $updates);
    }
    return self::said($changed, $this->t('Review the change: an enhancement, or a regression?'));
  }

  /**
   * The updates Delta-QA has not been able to take.
   *
   * The next runs of cron tell them again; an access refused may need more.
   */
  public function waiting(UntoldUpdates $updates): MarkupInterface {
    return self::said(
      $this->t('Delta-QA has not checked your site after @updates yet.', ['@updates' => $this->named($updates->names, $updates->more)]),
      $this->reason($updates->failure),
      $updates->failure->kind === FailureKind::AccessRefused
        ? $this->t('On the Delta-QA page, choose "Connect with another account".')
        : $this->t('The module tries again by itself.'),
    );
  }

  /**
   * The updates Delta-QA refused: no check followed them.
   */
  public function refused(UntoldUpdates $updates): MarkupInterface {
    return self::said(
      $this->t('Delta-QA did not check your site after @updates.', ['@updates' => $this->named($updates->names, $updates->more)]),
      $this->reason($updates->failure),
      $this->t('The next check will show what changed.'),
    );
  }

  /**
   * An update that is not over: nothing is told of it yet.
   */
  public function updateUnderWay(): MarkupInterface {
    return $this->t('This site is in maintenance mode, or has database updates to run: its latest updates will be checked once that is done.');
  }

  /**
   * What the admin says when a check would only see the maintenance page.
   */
  public function inMaintenance(): TranslatableMarkup {
    return $this->t('This site is in maintenance mode: Delta-QA would only see its maintenance page. First turn this mode off in Configuration > Development > Maintenance mode.');
  }

  /**
   * Software whose updates cannot be seen.
   *
   * @param non-empty-list<string> $names
   *   The names of its modules and themes.
   */
  public function withoutVersion(array $names): MarkupInterface {
    $software = implode(', ', array_slice($names, 0, self::NAMED));
    return $this->t('Delta-QA does not see the updates of modules or themes whose files give no version: @software. After you change one of them, choose "Check now".', [
      '@software' => count($names) > self::NAMED ? $this->t('@software and others', ['@software' => $software]) : $software,
    ]);
  }

  /**
   * Cron, that tells the updates, runs at another address than the site.
   *
   * @param string $cron
   *   The address it runs at.
   * @param string $site
   *   The one of the site.
   */
  public function cronElsewhere(string $cron, string $site): MarkupInterface {
    return $this->t('The last cron run used the address @cron, not the one of this site: updates are not reported to Delta-QA from there. Run cron at @site. With Drush, add --uri=@site.', [
      '@cron' => $cron,
      '@site' => $site,
    ]);
  }

  /**
   * Cron, that tells the updates, no longer runs.
   */
  public function cronLate(): MarkupInterface {
    return $this->t('Cron has not run recently on this site: Delta-QA does not know about its latest updates, and has not checked them. Look at Configuration > System > Cron, or ask your host to run cron at least once an hour. Meanwhile, choose "Check now" after each update.');
  }

  /**
   * Cron, that tells the updates, runs where the module cannot work.
   *
   * @param \Drupal\delta_qa\Obstacle $obstacle
   *   What stops the module there, and not in this page.
   */
  public function cronStopped(Obstacle $obstacle): MarkupInterface {
    return self::said(
      $this->t('Cron does not report the updates of this site to Delta-QA: it runs with another PHP installation, or with other settings, than this page.'),
      $this->obstacle($obstacle),
    );
  }

  /**
   * Why the latest check gave no result, and what to do.
   *
   * @param string|null $code
   *   Why it could not finish; NULL when a person cancelled it.
   * @param string|null $ticket
   *   What the support asks for; NULL without one.
   */
  public function failedCheck(?string $code, ?string $ticket): MarkupInterface {
    $reason = match ($code) {
      NULL => NULL,
      'SCAN_BOT_DETECTED'
        => $this->t('Your site refused Delta-QA (bot protection: captcha, Cloudflare, AWS…). Delta-QA does not bypass it: disable it for Delta-QA.'),
      'SCAN_NAVIGATION_TIMEOUT' => $this->t('A page of your site took too long to respond.'),
      'SCAN_NETWORK_ERROR' => $this->t('Your site was unreachable: network, DNS, certificate, or a redirect that never ends.'),
      'SCAN_SITE_ANSWERED_ERROR'
        => $this->t('Your site answered with an error instead of showing a page. Open your pages in a private window of your browser, as your visitors see them: if you see an error, it needs fixing on your site.'),
      'SCAN_SITE_REFUSED_REQUESTS'
        => $this->t('Your site refused files of its own pages, though the check asked for no more than a browser does: it limits its visitors.'),
      'SCAN_SERVER_PASSWORD_REQUIRED'
        => $this->t('Your server asks for a password before showing the pages. Save its username and password in the workspace settings of Delta-QA.'),
      'SCAN_LOCAL_ACCESS_NOT_ALLOWED'
        => $this->t('A page of your site requested an address of a private network, which Delta-QA cannot open. If your site needs it, ask your team to make it reachable from the Internet.'),
      'SITE_LOCAL_ACCESS_NOT_ALLOWED' => $this->privateAddress(),
      default => $ticket === NULL
        ? NULL
        : $this->t('If it happens again, write to support@delta-qa.com with this reference: @ticket.', ['@ticket' => $ticket]),
    };
    return self::said(
      $code === NULL ? $this->t('The latest check was cancelled.') : $this->t('Delta-QA could not finish the latest check of your site.'),
      $reason,
      $this->t('Choose "Check now" to run it again.'),
    );
  }

  /**
   * What the admin says when the site is not served in https.
   */
  public function refusal(): MarkupInterface {
    return self::said(
      $this->t('Delta-QA can connect a site only when its admin opens in HTTPS, at an address that starts with https://. Ask your host to turn on HTTPS, then come back to this page.'),
      $this->t('If this page already opens at https:// in your browser, a proxy in front of your site receives HTTPS without telling Drupal: ask your host to declare this proxy in settings.php (reverse_proxy).'),
    );
  }

  /**
   * What the admin says when visitors cannot open the home page.
   */
  public function homeClosed(): TranslatableMarkup {
    return $this->t('Visitors cannot open the home page of this site: Delta-QA would find an error there. First choose a page open to everyone in Configuration > System > Basic site settings.');
  }

  /**
   * Why the module cannot work, and what to do.
   */
  public function obstacle(Obstacle $obstacle): TranslatableMarkup {
    return match ($obstacle) {
      Obstacle::NoSodium => $this->noSodium(),
      Obstacle::Nowhere
        => $this->t('Delta-QA does not check this site: the address of Delta-QA written in settings.php (delta_qa_app_url) is not a web address. Correct it, for example: https://delta-qa.example.com'),
      Obstacle::Unfinished
        => $this->t('Check that cron and this page get the same values for hash_salt and delta_qa_app_url from settings.php. An environment variable may be missing where cron runs. If the values match, check Reports > Recent log messages.'),
    };
  }

  /**
   * What the admin says when this PHP has no sodium.
   */
  public function noSodium(): TranslatableMarkup {
    return $this->t('Delta-QA needs the sodium extension of PHP to keep the connection of this site confidential. Ask your host to turn it on.');
  }

  /**
   * Whole sentences, one after the other: none depends on the words of another.
   *
   * @param \Drupal\Component\Render\MarkupInterface $said
   *   The first sentence.
   * @param \Drupal\Component\Render\MarkupInterface|null ...$next
   *   The others; NULL for one there is no reason to say.
   */
  public static function said(MarkupInterface $said, ?MarkupInterface ...$next): MarkupInterface {
    foreach (array_filter($next) as $sentence) {
      $said = new FormattableMarkup('@said @sentence', ['@said' => $said, '@sentence' => $sentence]);
    }
    return $said;
  }

  /**
   * A sentence as a script shows it: it draws a text, never HTML.
   */
  public static function plain(MarkupInterface $sentence): string {
    return PlainTextOutput::renderFromHtml($sentence);
  }

  /**
   * Updates, as a sentence names them.
   *
   * @param list<string> $names
   *   The first of them.
   * @param bool $more
   *   Whether there are others.
   */
  private function named(array $names, bool $more): string|MarkupInterface {
    $named = implode(', ', $names);
    return $more ? $this->t('@updates and others', ['@updates' => $named]) : $named;
  }

  /**
   * What the admin says of a site that only answers inside a network.
   */
  private function privateAddress(): TranslatableMarkup {
    return $this->t('Your site is protected by your network: Delta-QA cannot reach it from the Internet. To use Delta-QA securely on this site, contact support@delta-qa.com for an On-Premise installation.');
  }

}
