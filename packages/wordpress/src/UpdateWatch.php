<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress;

use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Extension;

/**
 * Has the updates of the site told to Delta-QA, from WP-Cron: never while a page loads.
 *
 * What moved is read in the files ({@see InstalledSoftware}): WordPress only says when to look. It looks a moment after
 * the last update — the updates of one bulk are then told together —, as soon as WordPress has ended those it makes by
 * itself, and once an hour for what no event announces.
 */
final class UpdateWatch
{
    /** How long after an update it is told: the next one of the same bulk comes sooner. */
    private const QUIET_SECONDS = 120;

    /**
     * @param \Closure(): Extension $extension
     * @param string                $plugin    this plugin, as WordPress names it: `delta-qa/delta-qa.php`
     */
    public function __construct(
        private readonly \Closure $extension,
        private readonly string $plugin,
    ) {
    }

    public function register(): void
    {
        // An update, of this very plugin maybe: nothing is called there but what is loaded already.
        add_action('upgrader_process_complete', [$this, 'planReport'], 10, 0);
        // What the site starts to run is noted before it is updated.
        add_action('activated_plugin', [$this, 'planReport'], 10, 0);
        add_action('switch_theme', [$this, 'planReport'], 10, 0);
        add_action('automatic_updates_complete', [$this, 'reportAtOnce']);
        DeferredTask::ReportUpdates->runs($this->report(...));
        DeferredTask::Hourly->runs($this->everyHour(...));
        add_action('admin_init', [$this, 'planEveryHour']);
    }

    public function planReport(): void
    {
        DeferredTask::ReportUpdates->planIn(self::QUIET_SECONDS);
    }

    /**
     * The automatic updates are over, in the process that made them: they are told there, for one of them may leave a
     * site where WP-Cron itself runs no more. When this very plugin is among them, nothing of it runs in that process —
     * its classes are those of the version before —, and the report planned stands.
     *
     * @param mixed $results by type of update, each `{item, result, name, messages}`
     */
    public function reportAtOnce(mixed $results): void
    {
        foreach (is_array($results) && is_array($results['plugin'] ?? null) ? $results['plugin'] : [] as $update) {
            if (is_object($update) && AutomaticUpdates::key('plugin', $update->item ?? null) === $this->plugin) {
                return;
            }
        }
        try {
            $this->report();
        } catch (\Throwable $bug) {
            // WordPress has still to release the lock of its updates, and to tell the other plugins they are over.
            ErrorLog::bug($bug);
        }
    }

    public function planEveryHour(): void
    {
        if (!DeferredTask::Hourly->isPlanned() && ($this->extension)()->link->linked() !== null) {
            DeferredTask::Hourly->planEveryHour();
        }
    }

    private function report(): void
    {
        $again = ($this->extension)()->updates->report();
        if ($again !== null) {
            DeferredTask::ReportUpdates->planIn($again);
        }
    }

    private function everyHour(): void
    {
        // A report planned is an update that has just ended, or a wait Delta-QA asked for.
        if (!DeferredTask::ReportUpdates->isPlanned()) {
            $this->report();
        }
        ($this->extension)()->link->declareIfChanged();
    }
}
