<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress;

use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Extension;

/**
 * Says where updates are made that the site is not checked, and why: whoever counts on Delta-QA must learn it before
 * the next update. One reason at a time, the first that holds and that this person has not hidden. It leaves by itself
 * once that reason is gone.
 */
final class NotCheckedNotice
{
    public const HIDE_ACTION = 'delta_qa_hide_notice';

    private const SCREENS = ['dashboard', 'plugins', 'themes', 'update-core'];

    /**
     * The reasons each person has hidden, by the identifier of this person. A reason names since when it holds: the same
     * one, solved then back, is another.
     */
    private const HIDDEN_OPTION = 'delta_qa_hidden';

    /**
     * @param \Closure(): Extension $extension
     */
    public function __construct(private readonly \Closure $extension)
    {
    }

    public function register(): void
    {
        add_action('admin_notices', [$this, 'notice']);
        // A network makes its updates in an admin of its own, that speaks for its main site.
        add_action('network_admin_notices', [$this, 'notice']);
        add_action('admin_post_' . self::HIDE_ACTION, [$this, 'hide']);
    }

    public function notice(): void
    {
        $screen = preg_replace('/-network$/', '', get_current_screen()->id ?? '');
        if (!in_array($screen, self::SCREENS, true) || !current_user_can(AdminPage::CAPABILITY)) {
            return;
        }
        $reasons = array_diff_key($this->reasons(), array_flip(self::hiddenBy(get_current_user_id())));
        $reason = array_key_first($reasons);
        if ($reason === null) {
            return;
        }
        $page = ($this->extension)()->link->linked() === null ? __('Connect to Delta-QA', 'delta-qa') : __('Open the Delta-QA page', 'delta-qa');
        $hide = add_query_arg(
            ['action' => self::HIDE_ACTION, 'reason' => rawurlencode($reason), '_wpnonce' => wp_create_nonce(self::HIDE_ACTION)],
            admin_url('admin-post.php'),
        );
        wp_admin_notice(
            esc_html($reasons[$reason]) . ' <a href="' . esc_url(AdminPage::address()) . '">' . esc_html($page) . '</a>'
                . ' | <a href="' . esc_url($hide) . '">' . esc_html__('Hide this message', 'delta-qa') . '</a>',
            ['type' => 'warning'],
        );
    }

    /**
     * « Hide this message »: the person knows this reason, and goes back where they were. Those they hid before and that
     * no longer hold are forgotten.
     */
    public function hide(): void
    {
        if (!current_user_can(AdminPage::CAPABILITY)) {
            wp_die(esc_html__('Only an administrator of this site can change these settings. Sign in with an administrator account, or ask an administrator of the site.', 'delta-qa'), 403);
        }
        check_admin_referer(self::HIDE_ACTION);
        $reason = isset($_GET['reason']) && is_string($_GET['reason']) ? sanitize_text_field(wp_unslash($_GET['reason'])) : '';
        $person = get_current_user_id();
        $known = array_intersect(array_keys($this->reasons()), [$reason, ...self::hiddenBy($person)]);
        update_option(self::HIDDEN_OPTION, [$person => array_values($known)] + self::hidden(), false);
        wp_safe_redirect(wp_get_referer() ?: admin_url());
        exit;
    }

    public static function forget(): void
    {
        delete_option(self::HIDDEN_OPTION);
    }

    /**
     * @return array<string, string> what keeps the site from being checked: the sentence of each reason that holds, by
     *                               its name, the first to say first
     */
    private function reasons(): array
    {
        $extension = ($this->extension)();
        $unlinked = $extension->link->unlinked();
        $refused = $extension->updates->refused();
        $failed = $extension->link->failedCheck();
        $late = $extension->updates->late();
        $tasksLateSince = $extension->link->linked() === null ? null : DeferredTask::lateSince();
        $reasons = [];
        if ($unlinked !== null) {
            $reasons[self::named('unlinked', $extension->link->unlinkedMark())] = Messages::unlinked($unlinked);
        }
        if ($refused !== null) {
            $reasons[self::named('refused', $refused->failure->code, $refused->since)] = Messages::refused($refused);
        }
        if ($failed !== null) {
            $reasons[self::named('failed', $failed->code, $failed->after)] = Messages::failedCheck($failed->code, $failed->ticket);
        }
        if ($late !== null) {
            $reasons[self::named('waiting', $late->failure->kind->value, $late->since)] = Messages::waiting($late);
        }
        if ($tasksLateSince !== null) {
            $reasons[self::named('tasks', $tasksLateSince)] = Messages::tasksLate();
        }

        return $reasons;
    }

    private static function named(string|int|null ...$words): string
    {
        return implode(' ', array_filter($words, static fn (string|int|null $word): bool => $word !== null));
    }

    /**
     * @return list<string> the reasons this person has hidden
     */
    private static function hiddenBy(int $person): array
    {
        $hidden = self::hidden()[$person] ?? null;

        return is_array($hidden) ? array_values(array_filter($hidden, is_string(...))) : [];
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function hidden(): array
    {
        $hidden = get_option(self::HIDDEN_OPTION, []);

        return is_array($hidden) ? $hidden : [];
    }
}
