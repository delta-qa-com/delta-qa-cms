<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress;

use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Extension;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Link\Kept;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Link\Unlinked;

/**
 * The deletion of the plugin: each site of the network withdraws its access at Delta-QA, then forgets what the plugin
 * kept.
 *
 * WordPress gives a deletion no way to show a sentence nor to be cancelled: an access that cannot be withdrawn never
 * keeps the plugin in place. The error log says so; at Delta-QA, the access expires unused.
 */
final class Uninstallation
{
    /**
     * @param Extension|null $extension null when the address of Delta-QA is not one: nothing can be withdrawn there
     */
    public function __construct(private readonly ?Extension $extension)
    {
    }

    public function run(): void
    {
        if (is_multisite()) {
            foreach (get_sites(['fields' => 'ids', 'number' => 0]) as $site) {
                switch_to_blog($site);
                $this->leaveThisSite();
                restore_current_blog();
            }
        } else {
            $this->leaveThisSite();
        }
        AutomaticUpdates::forget();
    }

    private function leaveThisSite(): void
    {
        if ($this->extension !== null) {
            $left = $this->extension->link->disconnect();
            if ($left === Unlinked::AddressChanged) {
                ErrorLog::write('the plugin is deleted from ' . home_url() . ', which was connected at another address: the access of that site was not withdrawn. If the site moved here, withdraw it in Delta-QA.');
            } elseif ($left !== null) {
                ErrorLog::write('the plugin is deleted from ' . home_url() . ', whose secret keys changed since it was connected: its access could not be withdrawn. Withdraw it in Delta-QA.');
            }
        } else {
            $this->forget();
        }
        PendingJudgement::forget();
        NotCheckedNotice::forget();
        DeferredTask::clear();
    }

    private function forget(): void
    {
        $memory = new OptionMemory();
        if ($memory->read(Kept::Site) !== null) {
            ErrorLog::write('the plugin is deleted, but DELTA_QA_APP_URL is not a web address: the access of the site was not withdrawn. Withdraw it in Delta-QA.');
        }
        (new OptionConnectionStore())->forget();
        foreach (Kept::cases() as $kept) {
            $memory->forget($kept);
        }
    }
}
