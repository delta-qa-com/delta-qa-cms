<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress;

use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Campaign;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Extension;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Failure\Failure;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Link\LinkedSite;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Model\AutoVerify;

/**
 * The page of the plugin in the admin, « Delta-QA »: one gesture before the site is linked — « Connect to Delta-QA » —,
 * then the site linked, the updates that check it and « Check now ».
 *
 * The page never calls Delta-QA while it loads: its script reads the state of the site once it is shown
 * ({@see PageScript}).
 *
 * @phpstan-type Notice array{type: 'success'|'warning'|'error', message: string}
 */
final class AdminPage
{
    public const SLUG = 'delta-qa';

    public const CAPABILITY = 'manage_options';

    public const CONNECT_ACTION = 'delta_qa_connect';

    public const AUTO_VERIFY_ACTION = 'delta_qa_auto_verify';

    public const VERIFY_NOW_ACTION = 'delta_qa_verify_now';

    /** The field of the form that carries the three boxes. */
    public const BOXES_FIELD = 'delta_qa_auto_verify';

    /** Set on the page the window comes back to, once the connection is read: the window closes itself. */
    private const DONE_PARAMETER = 'delta-qa-done';

    /** What the page says once, of what this person has just done. */
    private const NOTICE_TRANSIENT = 'delta_qa_notice_';

    private const NOTICE_SECONDS = 900;

    /**
     * @param \Closure(): Extension $extension
     */
    public function __construct(
        private readonly \Closure $extension,
        private readonly ConnectionWindow $window,
        private readonly PendingJudgement $judgement,
        private readonly Campaign $campaign,
        private readonly string $appUrl,
    ) {
    }

    public function register(): void
    {
        add_action('admin_menu', [$this, 'addMenu']);
        add_action('admin_init', [$this, 'receiveReturn']);
        add_action('admin_post_' . self::CONNECT_ACTION, [$this, 'connect']);
        add_action('admin_post_' . self::AUTO_VERIFY_ACTION, [$this, 'saveAutoVerify']);
        add_action('admin_post_' . self::VERIFY_NOW_ACTION, [$this, 'verifyNow']);
    }

    /**
     * @return string the address of the page: where the window comes back
     */
    public static function address(): string
    {
        return admin_url('admin.php?page=' . self::SLUG);
    }

    /**
     * @return string what opens the window: « Connect to Delta-QA »
     */
    public static function connectAddress(): string
    {
        return add_query_arg(
            ['action' => self::CONNECT_ACTION, '_wpnonce' => wp_create_nonce(self::CONNECT_ACTION)],
            admin_url('admin-post.php'),
        );
    }

    public static function isRequested(): bool
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only reads which page of the admin is asked for.
        return isset($_GET['page']) && $_GET['page'] === self::SLUG;
    }

    public function addMenu(): void
    {
        add_menu_page(
            __('Delta-QA', 'delta-qa'),
            $this->judgement->menuTitle(),
            self::CAPABILITY,
            self::SLUG,
            [$this, 'render'],
            'dashicons-visibility',
        );
    }

    /**
     * « Connect to Delta-QA »: sends the window to Delta-QA.
     */
    public function connect(): void
    {
        if (!current_user_can(self::CAPABILITY)) {
            wp_die(esc_html__('Only an administrator of this site can connect it to Delta-QA. Sign in with an administrator account, or ask an administrator of the site.', 'delta-qa'), 403);
        }
        check_admin_referer(self::CONNECT_ACTION);
        try {
            $authorization = $this->window->open(get_current_user_id());
        } catch (\Throwable $failure) {
            $this->keepNotice(['type' => 'error', 'message' => Messages::of($failure)]);
            $this->closeTheWindow();
        }
        add_filter('allowed_redirect_hosts', static fn (array $hosts): array => [...$hosts, (string) wp_parse_url($authorization, PHP_URL_HOST)]);
        wp_safe_redirect($this->campaign->link($authorization, Campaign::CONNECT));
        exit;
    }

    /**
     * The window comes back to the page of the plugin with the answer of Delta-QA: it is read once, then the address
     * that carried the code is left.
     */
    public function receiveReturn(): void
    {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- the OAuth `state`, checked by the core, binds the return to the connection this person started.
        if (!self::isRequested() || !isset($_GET['state']) || (!isset($_GET['code']) && !isset($_GET['error']))) {
            return;
        }
        if (!current_user_can(self::CAPABILITY)) {
            wp_die(esc_html__('Only an administrator of this site can connect it to Delta-QA. Sign in with an administrator account, or ask an administrator of the site.', 'delta-qa'), 403);
        }
        $query = [];
        foreach (['code', 'state', 'iss', 'error', 'error_description'] as $name) {
            if (isset($_GET[$name]) && is_string($_GET[$name])) {
                $query[$name] = sanitize_text_field(wp_unslash($_GET[$name]));
            }
        }
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        // What a window before this one said no longer holds: without JavaScript, nothing has taken it away.
        $this->takeNotice();
        $notice = $this->connected($query);
        if ($notice !== null) {
            $this->keepNotice($notice);
        }
        $this->closeTheWindow();
    }

    /**
     * @param array<string, string> $query what the window came back with
     *
     * @return Notice|null what the page says besides the state of the site; null when there is nothing to add
     */
    public function connected(#[\SensitiveParameter] array $query): ?array
    {
        try {
            $notChecked = $this->window->comeBack(get_current_user_id(), $query);
        } catch (\Throwable $failure) {
            return ['type' => 'error', 'message' => Messages::of($failure)];
        }

        return $notChecked === null ? null : [
            'type' => 'warning',
            'message' => Messages::said(
                __('This site is connected, but its first check could not start.', 'delta-qa'),
                Messages::reason(Failure::of($notChecked)),
            ),
        ];
    }

    /**
     * « Save Changes »: the three boxes, written at Delta-QA.
     */
    public function saveAutoVerify(): void
    {
        if (!current_user_can(self::CAPABILITY)) {
            wp_die(esc_html__('Only an administrator of this site can change these settings. Sign in with an administrator account, or ask an administrator of the site.', 'delta-qa'), 403);
        }
        check_admin_referer(self::AUTO_VERIFY_ACTION);
        $posted = isset($_POST[self::BOXES_FIELD]) ? map_deep(wp_unslash($_POST[self::BOXES_FIELD]), 'sanitize_text_field') : [];
        $boxes = is_array($posted) ? array_map(static fn (int|string $box): string => sanitize_key((string) $box), array_keys($posted)) : [];
        $this->keepNotice($this->savedAutoVerify($boxes));
        $this->toThePage();
    }

    /**
     * @param list<string> $ticked the boxes ticked: `core`, `extensions`, `theme`
     *
     * @return Notice
     */
    public function savedAutoVerify(array $ticked): array
    {
        try {
            ($this->extension)()->link->setAutoVerify(new AutoVerify(in_array('core', $ticked, true), in_array('extensions', $ticked, true), in_array('theme', $ticked, true)));
        } catch (\Throwable $failure) {
            return ['type' => 'error', 'message' => Messages::of($failure)];
        }

        return ['type' => 'success', 'message' => __('Settings saved.', 'delta-qa')];
    }

    /**
     * « Check now »: Delta-QA checks this site, whatever its boxes.
     */
    public function verifyNow(): void
    {
        if (!current_user_can(self::CAPABILITY)) {
            wp_die(esc_html__('Only an administrator of this site can start a check. Sign in with an administrator account, or ask an administrator of the site.', 'delta-qa'), 403);
        }
        check_admin_referer(self::VERIFY_NOW_ACTION);
        $this->keepNotice($this->verifiedNow());
        $this->toThePage();
    }

    /**
     * @return Notice
     */
    public function verifiedNow(): array
    {
        try {
            ($this->extension)()->updates->checkNow();
        } catch (\Throwable $failure) {
            return ['type' => 'error', 'message' => Messages::of($failure)];
        }

        return ['type' => 'success', 'message' => __('Check started.', 'delta-qa')];
    }

    public function render(): void
    {
        if (!current_user_can(self::CAPABILITY)) {
            return;
        }
        $done = isset($_GET[self::DONE_PARAMETER]); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only says the window may close itself.
        // The page the window comes back to leaves at once: the page that stays says the notice too, this one only to a
        // browser without JavaScript, where it stays.
        $notice = $done ? $this->notice() : $this->takeNotice();
        $link = ($this->extension)()->link;
        $site = $link->linked();
        $reason = $link->unlinked();
        $unlinked = $reason === null ? null : Messages::unlinked($reason);
        echo '<div class="wrap delta-qa"' . ($done ? ' data-delta-qa-done="1"' : '') . '>';
        echo '<h1>' . esc_html__('Delta-QA', 'delta-qa') . '</h1>';
        if ($notice !== null && $notice['message'] !== $unlinked) {
            self::say($notice['type'], esc_html($notice['message']));
        }
        if ($unlinked !== null) {
            self::say('warning', esc_html($unlinked));
        }
        if ($site === null) {
            $this->renderConnect();
        } else {
            $this->renderLinked($site);
        }
        echo '</div>';
    }

    /**
     * @return array{core: string, extensions: string, theme: string} each box, by the updates it names
     */
    public static function boxes(): array
    {
        return [
            'core' => __('WordPress', 'delta-qa'),
            'extensions' => __('Plugins', 'delta-qa'),
            'theme' => __('Theme', 'delta-qa'),
        ];
    }

    private function renderConnect(): void
    {
        self::say('info', esc_html__('After each update, Delta-QA takes screenshots of the main pages of this site and shows you what changed.', 'delta-qa'));
        echo '<div class="card delta-qa__box">';
        echo '<h2>' . esc_html__('Connect this site to Delta-QA', 'delta-qa') . '</h2>';
        echo '<p>' . esc_html__('A window opens: sign in, or create your free account. No key to copy.', 'delta-qa') . '</p>';
        if (ReturnAddressPolicy::accepts(self::address())) {
            echo '<p><a class="button button-primary" data-delta-qa-connect href="' . esc_url(self::connectAddress()) . '">'
                . esc_html__('Connect to Delta-QA', 'delta-qa') . '</a></p>';
        } else {
            echo '<p class="delta-qa__refused">' . esc_html(ReturnAddressPolicy::refusal()) . '</p>';
        }
        echo '</div>';
    }

    private function renderLinked(LinkedSite $site): void
    {
        self::say('success', sprintf(
            /* translators: %s: the address of the site */
            esc_html__('This site is connected to Delta-QA: %s.', 'delta-qa'),
            '<b>' . esc_html((string) wp_parse_url($site->url, PHP_URL_HOST)) . '</b>',
        ) . ' <a href="' . esc_url($this->campaign->link(rtrim($this->appUrl, '/') . '/sites', Campaign::SEE_SITE)) . '" target="_blank" rel="noopener">'
            . esc_html__('See in Delta-QA', 'delta-qa') . '</a> | <a data-delta-qa-connect href="' . esc_url(self::connectAddress()) . '">'
            . esc_html__('Connect with another account', 'delta-qa') . '</a>');
        $this->renderWhatIsNotChecked();
        self::say('warning', esc_html__('This page needs JavaScript to show the state of your site and to save your choices. Turn it on in your browser, then reload this page.', 'delta-qa'), 'hide-if-js');
        echo '<p class="delta-qa__status hide-if-no-js" data-delta-qa-status aria-live="polite"><span class="spinner is-active"></span></p>';
        echo '<p class="delta-qa__photo" data-delta-qa-photo></p>';
        $this->renderSettings();
    }

    /**
     * The updates no check followed yet — those Delta-QA has not been able to take, those it refused —, and the tasks of
     * the site that no longer tell them. How the latest check ended, the script of the page says.
     */
    private function renderWhatIsNotChecked(): void
    {
        $updates = ($this->extension)()->updates;
        $waiting = $updates->waiting();
        if ($waiting !== null) {
            self::say('warning', esc_html(Messages::waiting($waiting)));
        }
        $refused = $updates->refused();
        if ($refused !== null) {
            self::say('error', esc_html(Messages::refused($refused)));
        }
        if (DeferredTask::lateSince() !== null) {
            self::say('warning', esc_html(Messages::tasksLate()));
        }
    }

    /**
     * The updates that check the site — one box each, ticked until Delta-QA says how they are —, and « Check now ». The
     * boxes are read once the page is shown ({@see PageScript}): until then they wait, disabled.
     */
    private function renderSettings(): void
    {
        $post = admin_url('admin-post.php');
        echo '<form id="delta-qa-verify-now" method="post" action="' . esc_url($post) . '">'
            . '<input type="hidden" name="action" value="' . esc_attr(self::VERIFY_NOW_ACTION) . '">';
        wp_nonce_field(self::VERIFY_NOW_ACTION);
        echo '</form>';
        echo '<form class="delta-qa__settings" method="post" action="' . esc_url($post) . '">'
            . '<input type="hidden" name="action" value="' . esc_attr(self::AUTO_VERIFY_ACTION) . '">';
        wp_nonce_field(self::AUTO_VERIFY_ACTION);
        echo '<p class="delta-qa__auto-status" data-delta-qa-auto-status></p>';
        echo '<table class="form-table" role="presentation"><tr><th scope="row">'
            . esc_html__('Check the site after updates of', 'delta-qa') . '</th><td>'
            . '<fieldset data-delta-qa-boxes disabled><legend class="screen-reader-text">'
            . esc_html__('Check the site after updates of', 'delta-qa') . '</legend>';
        foreach (self::boxes() as $box => $label) {
            echo '<label><input type="checkbox" name="' . esc_attr(self::BOXES_FIELD . '[' . $box . ']') . '" value="1" data-delta-qa-box="'
                . esc_attr($box) . '" checked> ' . esc_html($label) . '</label><br>';
        }
        echo '<p class="description">' . esc_html__('Including the automatic updates WordPress installs on its own.', 'delta-qa') . '</p>';
        echo '</fieldset></td></tr><tr><th scope="row">' . esc_html__('Without waiting for an update', 'delta-qa') . '</th><td>'
            . '<button type="submit" class="button" form="delta-qa-verify-now">' . esc_html__('Check now', 'delta-qa') . '</button>'
            . '<p class="description">' . esc_html__('Takes new screenshots of your pages now. Also available in Delta-QA.', 'delta-qa') . '</p></td></tr></table>';
        echo '<p class="submit"><button type="submit" class="button button-primary" data-delta-qa-save disabled>'
            . esc_html__('Save Changes', 'delta-qa') . '</button></p></form>';
    }

    /**
     * A notice that stays where it is written in the page.
     */
    private static function say(string $type, string $html, string ...$classes): void
    {
        wp_admin_notice($html, ['type' => $type, 'additional_classes' => ['inline', ...array_values($classes)]]);
    }

    /**
     * @param Notice $notice
     */
    private function keepNotice(array $notice): void
    {
        set_transient(self::NOTICE_TRANSIENT . get_current_user_id(), $notice, self::NOTICE_SECONDS);
    }

    /**
     * @return Notice|null what there is to say, said once
     */
    private function takeNotice(): ?array
    {
        $notice = $this->notice();
        delete_transient(self::NOTICE_TRANSIENT . get_current_user_id());

        return $notice;
    }

    /**
     * @return Notice|null
     */
    private function notice(): ?array
    {
        $notice = get_transient(self::NOTICE_TRANSIENT . get_current_user_id());
        $type = is_array($notice) ? $notice['type'] ?? null : null;
        $message = is_array($notice) ? $notice['message'] ?? null : null;

        return in_array($type, ['success', 'warning', 'error'], true) && is_string($message) ? ['type' => $type, 'message' => $message] : null;
    }

    /**
     * Back to the page of the plugin, which says what was done.
     */
    private function toThePage(): never
    {
        wp_safe_redirect(self::address());
        exit;
    }

    /**
     * Leaves the address that carried the answer for the page of the plugin, which closes the window it opens in.
     */
    private function closeTheWindow(): never
    {
        wp_safe_redirect(add_query_arg(self::DONE_PARAMETER, '1', self::address()));
        exit;
    }
}
