<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress;

use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Exception\ApiException;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Exception\DeltaQaException;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\OAuth\OAuthClient;

/**
 * The deletion of the plugin: withdraws the access of this site at Delta-QA, then deletes what the plugin keeps.
 *
 * WordPress gives a deletion no way to show a sentence nor to be cancelled: a failure that stopped it would leave
 * the plugin in place, and the person unable to delete it while Delta-QA cannot be reached. So a withdrawal that
 * fails never stops the deletion: it is said in the error log of the site — what failed, the ticket to quote, and
 * that the access is withdrawn in Delta-QA —, and the settings are deleted all the same, the tokens with them. A
 * failure the plugin does not know stops the deletion, after the settings are deleted.
 */
final class Uninstallation
{
    /**
     * @param \Closure(string): void $report writes a sentence in the error log of the site
     */
    public function __construct(
        private readonly OptionConnectionStore $store,
        private readonly OAuthClient $oauth,
        private readonly \Closure $report,
    ) {
    }

    public function run(): void
    {
        try {
            $this->withdraw();
        } finally {
            delete_option(OptionConnectionStore::OPTION);
            delete_option(Linking::CLIENT_OPTION);
            delete_option(Linking::SITE_OPTION);
            delete_option(Linking::UNLINKED_OPTION);
            delete_option(UpdateDelivery::FAILURE_OPTION);
            wp_clear_scheduled_hook(UpdateDelivery::HOOK);
            delete_option(PendingJudgement::OPTION);
            delete_transient(PendingJudgement::FRESH_TRANSIENT);
            wp_clear_scheduled_hook(PendingJudgement::HOOK);
        }
    }

    private function withdraw(): void
    {
        try {
            $connection = $this->store->load();
            if ($connection !== null) {
                $this->oauth->revoke($connection);
            }
        } catch (DeltaQaException | UnreadableSecretException $failure) {
            ($this->report)(sprintf(
                'Delta-QA: the plugin is deleted, but the access of this site could not be withdrawn at Delta-QA (%s%s). Withdraw it in Delta-QA.',
                (new \ReflectionClass($failure))->getShortName(),
                $failure instanceof ApiException ? ', ticket ' . $failure->ticket : '',
            ));
        }
    }
}
