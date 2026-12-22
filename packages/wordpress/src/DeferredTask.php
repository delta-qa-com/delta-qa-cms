<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress;

/**
 * What the plugin leaves to WP-Cron, so that no page waits for Delta-QA: each task is one event, planned once.
 */
enum DeferredTask: string
{
    /** Tells Delta-QA what an update moved, a moment after it, and again as long as Delta-QA cannot take it. */
    case ReportUpdates = 'delta_qa_report_updates';

    /** Tells what no event of WordPress announced — files sent by FTP, by Git —, and what the site declares anew. */
    case Hourly = 'delta_qa_hourly';

    /** Reads the state of the site at Delta-QA, for the notices of the admin. */
    case ReadSite = 'delta_qa_read_site';

    /** WP-Cron runs when someone visits the site: a night without a visitor leaves its tasks late. */
    private const LATE_SECONDS = 10800;

    /** The visit that finds them late is the one that starts them: they get this time to catch up. */
    private const CATCHING_UP_SECONDS = 600;

    /** The run found late, and when it was found so first. */
    private const FOUND_LATE_TRANSIENT = 'delta_qa_late';

    private const FOUND_LATE_SECONDS = 2592000;

    /**
     * Names what the task does, when WP-Cron runs it — never in a process that has just updated the site: this very
     * plugin may be what it replaced, and the classes in memory are then no longer those of its files. That update
     * plans a report again, and the other tasks come back by themselves.
     *
     * @param \Closure(): void $task
     */
    public function runs(\Closure $task): void
    {
        add_action($this->value, static function () use ($task): void {
            if (did_action('upgrader_process_complete') === 0) {
                $task();
            }
        });
    }

    /**
     * Plans the task, in place of the same one planned before.
     */
    public function planIn(int $seconds): void
    {
        wp_clear_scheduled_hook($this->value);
        $this->planned(wp_schedule_single_event(time() + $seconds, $this->value, [], true));
    }

    public function planEveryHour(): void
    {
        $this->planned(wp_schedule_event(time(), 'hourly', $this->value, [], true));
    }

    public function isPlanned(): bool
    {
        return wp_next_scheduled($this->value) !== false;
    }

    /**
     * @return int|null when the tasks that tell the updates should have run, once WP-Cron no longer runs them: they are
     *                  hours late, and the visit of an administrator has not started them; null when it runs them
     */
    public static function lateSince(): ?int
    {
        $now = time();
        $runs = array_filter([wp_next_scheduled(self::ReportUpdates->value), wp_next_scheduled(self::Hourly->value)], is_int(...));
        $first = $runs === [] ? $now : min($runs);
        if ($now - $first <= self::LATE_SECONDS) {
            return null;
        }
        // Which run is late is kept: once WP-Cron has run it, the one found late after another quiet night is another.
        $found = get_transient(self::FOUND_LATE_TRANSIENT);
        // A clock put back leaves in the future what was noted before.
        if (!is_array($found) || ($found['run'] ?? null) !== $first || !is_int($found['at'] ?? null) || $found['at'] > $now) {
            set_transient(self::FOUND_LATE_TRANSIENT, ['run' => $first, 'at' => $now], self::FOUND_LATE_SECONDS);

            return null;
        }

        return $now - $found['at'] > self::CATCHING_UP_SECONDS ? $first : null;
    }

    /**
     * Forgets every task planned on this site: the plugin no longer runs there.
     */
    public static function clear(): void
    {
        foreach (self::cases() as $task) {
            wp_clear_scheduled_hook($task->value);
        }
        delete_transient(self::FOUND_LATE_TRANSIENT);
    }

    private function planned(bool|\WP_Error $answer): void
    {
        // Another request planned the same task meanwhile: once is enough.
        if ($answer instanceof \WP_Error && $answer->get_error_code() !== 'duplicate_event') {
            ErrorLog::write('WP-Cron refused the task ' . $this->value . ': ' . $answer->get_error_message());
        }
    }
}
