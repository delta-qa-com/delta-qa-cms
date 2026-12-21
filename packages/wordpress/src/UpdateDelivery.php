<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress;

use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Exception\ApiException;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Exception\DeltaQaException;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Exception\SiteNotFoundException;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Exception\SiteVerificationBusyException;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Model\Update;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Model\UpdateItem;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Model\UpdateKind;

/**
 * Says each finished update to Delta-QA, from WP-Cron: never while a page loads.
 *
 * {@see plan()} schedules one single event per call — an update of more than twenty pieces of software is said in
 * parts, which the verification still waiting its turn takes together. {@see send()} makes the call. While a
 * verification visits the pages, Delta-QA refuses the update: it is planned again {@see RETRY_SECONDS} later,
 * {@see MAX_ATTEMPTS} times at most. A call given up is said in the error log of the site — never a token — and
 * on the page of the plugin, until a call goes through or the person verifies the site.
 */
final class UpdateDelivery
{
    /** The WP-Cron event that says one part of an update. */
    public const HOOK = 'delta_qa_send_update';

    /** How long a refused call waits before it is sent again: a verification of a site lasts minutes. */
    public const RETRY_SECONDS = 300;

    /** The calls of one part, the first one included: two hours of verification at most. */
    public const MAX_ATTEMPTS = 24;

    /** The latest update that could not be said to Delta-QA: the sentence the page of the plugin shows. */
    public const FAILURE_OPTION = 'delta_qa_update_failure';

    /**
     * @param \Closure(string): void $report writes a sentence in the error log of the site
     */
    public function __construct(
        private readonly Linking $linking,
        private readonly \Closure $report,
    ) {
    }

    public function register(): void
    {
        add_action(self::HOOK, [$this, 'send'], 10, 2);
    }

    /**
     * Plans the calls that say what moved, sent by WP-Cron as soon as it runs. Nothing is planned when nothing moved,
     * or when the site is not linked.
     *
     * @param list<UpdateItem> $items what moved, each from its version to the next
     */
    public function plan(UpdateKind $kind, bool $automatic, array $items): void
    {
        if ($this->linking->linkedSite() === null) {
            return;
        }
        foreach (Update::inParts($kind, $automatic, $items) as $part) {
            $this->schedule(time(), $part, 1);
        }
    }

    /**
     * The WP-Cron event: says one part of an update to Delta-QA.
     *
     * @param array<array-key, mixed> $update  the part, as {@see Update::toJson()} keeps it
     * @param int                     $attempt this call, 1 for the first
     */
    public function send(array $update, int $attempt): void
    {
        $part = Update::fromJson($update);
        try {
            $this->linking->updateFinished($part);
            delete_option(self::FAILURE_OPTION);
        } catch (SiteVerificationBusyException $busy) {
            if ($attempt < self::MAX_ATTEMPTS) {
                $this->schedule(time() + self::RETRY_SECONDS, $part, $attempt + 1);

                return;
            }
            $this->giveUp($part, __('An earlier check of this site was still running two hours later, so this update could not be added to it.', 'delta-qa'), $busy);
        } catch (SiteNotFoundException | SiteNotLinkedException $unlinked) {
            // The page of the plugin says the site is no longer linked; nothing more leaves for it.
            ($this->report)(sprintf('Delta-QA: the update %s was not said to Delta-QA: this site is no longer linked (%s).', self::named($part), (new \ReflectionClass($unlinked))->getShortName()));
        } catch (DeltaQaException | UnreadableSecretException $failure) {
            $this->giveUp($part, Messages::of($failure), $failure);
        }
    }

    /**
     * Says, on the page of the plugin and in the error log, that something that moved was not said to Delta-QA.
     *
     * @param string $what   what moved, as a verification would name it
     * @param string $reason why it was not said, in a sentence of the person's language
     */
    public function fail(string $what, string $reason, \Throwable $cause): void
    {
        update_option(self::FAILURE_OPTION, sprintf(
            /* translators: 1: what the update moved (« WooCommerce 9.5 → 9.5.1 »); 2: why it was not said, in a sentence */
            __('Your site was not checked after the update %1$s. Reason: %2$s To check it now, choose "Check now".', 'delta-qa'),
            $what,
            $reason,
        ), false);
        ($this->report)(sprintf(
            'Delta-QA: the update %s was not said to Delta-QA (%s%s); no verification follows it.',
            $what,
            (new \ReflectionClass($cause))->getShortName(),
            $cause instanceof ApiException ? ', ' . $cause->errorCode . ', ticket ' . $cause->ticket : '',
        ));
    }

    /**
     * @return string|null the sentence that says the latest update not said to Delta-QA, null when none
     */
    public static function failure(): ?string
    {
        $failure = get_option(self::FAILURE_OPTION, null);

        return is_string($failure) ? $failure : null;
    }

    /**
     * The verification of the site covers what was not said: the person verified it.
     */
    public static function forgetFailure(): void
    {
        delete_option(self::FAILURE_OPTION);
    }

    private function giveUp(Update $part, string $reason, \Throwable $cause): void
    {
        $this->fail(self::named($part), $reason, $cause);
    }

    private function schedule(int $timestamp, Update $part, int $attempt): void
    {
        $planned = wp_schedule_single_event($timestamp, self::HOOK, [$part->toJson(), $attempt], true);
        // The same part already planned within ten minutes is the same call: WordPress keeps one.
        if ($planned instanceof \WP_Error && $planned->get_error_code() !== 'duplicate_event') {
            $this->fail(self::named($part), $planned->get_error_message(), new \RuntimeException('WP-Cron refused the event: ' . $planned->get_error_code()));
        }
    }

    /**
     * @return string what a part moved, as a verification names it: « WooCommerce 9.5 → 9.5.1, Yoast SEO 24.0 → 24.1 »
     */
    private static function named(Update $part): string
    {
        return implode(', ', array_map(
            static fn (UpdateItem $item): string => $item->name . ' ' . $item->from . ' → ' . $item->to,
            $part->items,
        ));
    }
}
