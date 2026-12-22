<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress;

use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Exception\AuthorizationResponseException;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Exception\ConnectionLostException;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Exception\DeltaQaException;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Exception\ErrorCode;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Exception\OAuthErrorException;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Exception\PlanLimitReachedException;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Exception\SiteNotFoundException;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Exception\SiteNotLinkedException;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Failure\Failure;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Failure\FailureKind;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Link\Unlinked;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Updates\UntoldUpdates;

/**
 * What the admin says of a failure, in the language of the person who reads. Never a token, never the text of an
 * exception, never a sentence Delta-QA wrote: its codes are said here.
 */
final class Messages
{
    /**
     * @param \Throwable $failure why what a person has just asked did not go through
     *
     * @throws \Throwable the failure itself, when it is none the plugin knows: it is not hidden behind a sentence
     */
    public static function of(\Throwable $failure): string
    {
        return match (true) {
            $failure instanceof NoAuthorizationUnderWayException, $failure instanceof AuthorizationResponseException
                => __('The connection took too long, or was opened twice. Choose "Connect to Delta-QA" again, and finish in the window within 15 minutes.', 'delta-qa'),
            $failure instanceof ReturnAddressRefusedException => ReturnAddressPolicy::refusal(),
            $failure instanceof UnnamedTimezoneException
                => __('Delta-QA needs the time zone of this site as a city. In Settings > General, choose the city nearest to you instead of a UTC offset, save, then choose "Connect to Delta-QA" again.', 'delta-qa'),
            $failure instanceof ConnectionLostException => self::unlinked($failure->reason),
            $failure instanceof SiteNotFoundException => self::unlinked(Unlinked::Removed),
            $failure instanceof SiteNotLinkedException
                => __('This site is not connected to Delta-QA yet. Choose "Connect to Delta-QA" first.', 'delta-qa'),
            $failure instanceof PlanLimitReachedException && ($failure->params['limit'] ?? null) === 'SCENARIOS'
                => __('Your Delta-QA plan does not allow another site: each site counts as a journey. Move to a higher plan in Delta-QA, then choose "Connect to Delta-QA" again.', 'delta-qa'),
            $failure instanceof DeltaQaException && $failure->kind() === FailureKind::Passing
                => self::said(self::reason(Failure::of($failure)), __('Your site is not affected: try again in a few minutes.', 'delta-qa')),
            $failure instanceof OAuthErrorException && $failure->error === 'access_denied'
                => __('You cancelled the connection: nothing changed. Choose "Connect to Delta-QA" when you are ready.', 'delta-qa'),
            $failure instanceof OAuthErrorException
                => sprintf(
                    /* translators: %s: the OAuth error code Delta-QA answered */
                    __('The connection did not go through (%s). Choose "Connect to Delta-QA" again. If it fails again, write to support@delta-qa.com with this code.', 'delta-qa'),
                    $failure->error,
                ),
            $failure instanceof DeltaQaException => self::reason(Failure::of($failure)),
            default => throw $failure,
        };
    }

    /**
     * Why Delta-QA did not take a call, without what to do: it may be told again by itself.
     */
    public static function reason(Failure $failure): string
    {
        $known = match ($failure->code) {
            ErrorCode::PlanLimitReached->value
                => __('This month\'s checkpoints are used up: checks resume on the 1st of next month, or as soon as you move to a higher plan.', 'delta-qa'),
            ErrorCode::SiteAddressPrivate->value => self::privateAddress(),
            ErrorCode::SiteNotActive->value
                => __('This site is suspended or archived in Delta-QA: reactivate or restore it there first.', 'delta-qa'),
            ErrorCode::SiteWithoutPage->value
                => __('This site has no page to check: add one in Delta-QA first.', 'delta-qa'),
            ErrorCode::SiteVerificationBusy->value => __('A check of this site is under way.', 'delta-qa'),
            default => null,
        };

        return match (true) {
            $known !== null => $known,
            $failure->kind === FailureKind::AccessRefused
                => __('Delta-QA refuses this site\'s connection: the person who connected it may have left the workspace, or lost their role in it.', 'delta-qa'),
            $failure->code === null, $failure->code === ErrorCode::ServerStarting->value
                => __('Delta-QA could not be reached.', 'delta-qa'),
            $failure->ticket === null
                => sprintf(
                    /* translators: %s: the error code Delta-QA answered */
                    __('Delta-QA answered with an error (%s).', 'delta-qa'),
                    $failure->code,
                ),
            default
                => sprintf(
                    /* translators: 1: the error code Delta-QA answered; 2: the reference the support asks for */
                    __('Delta-QA answered with an error (%1$s). If you need help, write to support@delta-qa.com with this reference: %2$s.', 'delta-qa'),
                    $failure->code,
                    $failure->ticket,
                ),
        };
    }

    /**
     * Why a site that was connected is no longer, and what to do.
     */
    public static function unlinked(Unlinked $reason): string
    {
        return match ($reason) {
            Unlinked::Removed
                => __('This site was removed from Delta-QA, so it is no longer checked. Choose "Connect to Delta-QA" to add it back.', 'delta-qa'),
            Unlinked::Withdrawn
                => __('Delta-QA no longer accepts this site\'s connection, so this site is no longer checked. This happens when its access is withdrawn in Delta-QA, or when a backup of the site is restored. Choose "Connect to Delta-QA" to check it again.', 'delta-qa'),
            Unlinked::KeysChanged
                => __('This site needs to connect to Delta-QA again: its connection is locked with the security keys of the site, and these keys changed. Hosts change them, for example, when they move a site. Choose "Connect to Delta-QA".', 'delta-qa'),
            Unlinked::AddressChanged
                => __('This site was connected to Delta-QA at another address, so nothing is checked here. If it moved, or if this copy should be checked too, choose "Connect to Delta-QA": the connection of the original site does not change.', 'delta-qa'),
        };
    }

    /**
     * The updates Delta-QA has not been able to take, and why. The next tasks tell them again; an access refused may
     * need more.
     */
    public static function waiting(UntoldUpdates $updates): string
    {
        return self::said(
            /* translators: %s: the updates: « WooCommerce 9.4 → 9.5, Yoast SEO 24.0 → 24.1 » */
            sprintf(__('Delta-QA has not checked your site after %s yet.', 'delta-qa'), self::named($updates->names, $updates->more)),
            self::reason($updates->failure),
            $updates->failure->kind === FailureKind::AccessRefused
                ? __('On the Delta-QA page, choose "Connect with another account".', 'delta-qa')
                : __('The plugin tries again by itself.', 'delta-qa'),
        );
    }

    /**
     * The updates Delta-QA refused, and why: no check followed them.
     */
    public static function refused(UntoldUpdates $updates): string
    {
        return self::said(
            /* translators: %s: the updates: « WooCommerce 9.4 → 9.5, Yoast SEO 24.0 → 24.1 » */
            sprintf(__('Delta-QA did not check your site after %s.', 'delta-qa'), self::named($updates->names, $updates->more)),
            self::reason($updates->failure),
            __('The next check will show what changed.', 'delta-qa'),
        );
    }

    /**
     * WP-Cron, that tells the updates, no longer runs.
     */
    public static function tasksLate(): string
    {
        return __('The scheduled tasks of this site have not run for several hours: Delta-QA does not know about its latest updates, and has not checked them. Ask your host to run them (WP-Cron) at least once an hour. Meanwhile, choose "Check now" after each update.', 'delta-qa');
    }

    /**
     * @param list<string> $names software, or updates
     * @param bool         $more  whether there are others
     */
    public static function named(array $names, bool $more): string
    {
        $named = implode(', ', $names);

        /* translators: %s: the first of the updates: « WooCommerce 9.5, Yoast SEO 24.1 » */
        return $more ? sprintf(__('%s and others', 'delta-qa'), $named) : $named;
    }

    /**
     * Why the latest check gave no result, and what to do.
     *
     * @param string|null $code   why it could not finish; null when a person cancelled it
     * @param string|null $ticket what the support asks for; null without one
     */
    public static function failedCheck(?string $code, ?string $ticket): string
    {
        $reason = match ($code) {
            null => null,
            'SCAN_BOT_DETECTED'
                => __('Your site refused Delta-QA (bot protection: captcha, Cloudflare, AWS…). Delta-QA does not bypass it: disable it for Delta-QA.', 'delta-qa'),
            'SCAN_NAVIGATION_TIMEOUT' => __('A page of your site took too long to respond.', 'delta-qa'),
            'SCAN_NETWORK_ERROR' => __('Your site was unreachable: network, DNS, certificate, or a redirect that never ends.', 'delta-qa'),
            'SCAN_SITE_ANSWERED_ERROR'
                => __('Your site answered with an error instead of showing a page. Open your pages in a private window of your browser, as your visitors see them: if you see an error, it needs fixing on your site.', 'delta-qa'),
            'SCAN_SITE_REFUSED_REQUESTS'
                => __('Your site refused files of its own pages, though the check asked for no more than a browser does: it limits its visitors.', 'delta-qa'),
            'SCAN_SERVER_PASSWORD_REQUIRED'
                => __('Your server asks for a password before showing the pages. Save its username and password in the workspace settings of Delta-QA.', 'delta-qa'),
            'SCAN_LOCAL_ACCESS_NOT_ALLOWED'
                => __('A page of your site requested an address of a private network, which Delta-QA cannot open. If your site needs it, ask your team to make it reachable from the Internet.', 'delta-qa'),
            'SITE_LOCAL_ACCESS_NOT_ALLOWED' => self::privateAddress(),
            default => $ticket === null ? null : sprintf(
                /* translators: %s: the reference the support asks for */
                __('If it happens again, write to support@delta-qa.com with this reference: %s.', 'delta-qa'),
                $ticket,
            ),
        };

        return self::said(
            $code === null ? __('The latest check was cancelled.', 'delta-qa') : __('Delta-QA could not finish the latest check of your site.', 'delta-qa'),
            $reason,
            __('Choose "Check now" to run it again.', 'delta-qa'),
        );
    }

    /**
     * @param string|null ...$sentences whole sentences: none depends on the words of another
     */
    public static function said(?string ...$sentences): string
    {
        return implode(' ', array_filter($sentences, is_string(...)));
    }

    private static function privateAddress(): string
    {
        return __('Your site is protected by your network: Delta-QA cannot reach it from the Internet. To use Delta-QA securely on this site, contact support@delta-qa.com for an On-Premise installation.', 'delta-qa');
    }
}
