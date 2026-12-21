<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress;

use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Campaign;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Exception\SitePhotoNotFoundException;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Model\AutoVerify;

/**
 * The page of the plugin in the admin, « Delta-QA »: one gesture before the site is linked — « Connect to Delta-QA »
 * —, then the site linked and the state of its first verification.
 *
 * The page never calls Delta-QA while it loads: the state is read once it is shown, by the script of the page
 * ({@see status()}), then the latest photo of the home page ({@see photo()}), which the server of this site reads
 * from Delta-QA: the access to Delta-QA never reaches the browser.
 */
final class AdminPage
{
    public const CAPABILITY = 'manage_options';

    public const CONNECT_ACTION = 'delta_qa_connect';

    public const STATUS_ACTION = 'delta_qa_status';

    public const PHOTO_ACTION = 'delta_qa_photo';

    public const AUTO_VERIFY_ACTION = 'delta_qa_auto_verify';

    public const VERIFY_NOW_ACTION = 'delta_qa_verify_now';

    /** The field of the form that carries the three boxes. */
    public const BOXES_FIELD = 'delta_qa_auto_verify';

    /** Set on the page the window comes back to, once the connection is read: the window closes itself. */
    private const DONE_PARAMETER = 'delta-qa-done';

    private const NOTICE_TRANSIENT = 'delta_qa_notice_';

    public function __construct(
        private readonly Linking $linking,
        private readonly PendingJudgement $judgement,
        private readonly string $appUrl,
        private readonly Campaign $campaign,
        private readonly string $pluginFile,
        private readonly string $version,
    ) {
    }

    public function register(): void
    {
        add_action('admin_menu', [$this, 'addMenu']);
        add_action('admin_init', [$this, 'receiveReturn']);
        add_action('admin_post_' . self::CONNECT_ACTION, [$this, 'connect']);
        add_action('wp_ajax_' . self::STATUS_ACTION, [$this, 'status']);
        add_action('wp_ajax_' . self::PHOTO_ACTION, [$this, 'photo']);
        add_action('admin_post_' . self::AUTO_VERIFY_ACTION, [$this, 'saveAutoVerify']);
        add_action('admin_post_' . self::VERIFY_NOW_ACTION, [$this, 'verifyNow']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue']);
    }

    public function addMenu(): void
    {
        add_menu_page(
            __('Delta-QA', 'delta-qa'),
            PendingJudgement::menuTitle(esc_html__('Delta-QA', 'delta-qa')),
            self::CAPABILITY,
            Linking::PAGE,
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
            $authorization = $this->linking->start(get_current_user_id());
        } catch (\Throwable $failure) {
            $this->keepNotice(['type' => 'error', 'message' => Messages::of($failure)]);
            $this->backToThePage();
        }
        add_filter('allowed_redirect_hosts', fn (array $hosts): array => [...$hosts, (string) wp_parse_url($authorization, PHP_URL_HOST)]);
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
        $page = isset($_GET['page']) && is_string($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
        if ($page !== Linking::PAGE || !isset($_GET['state']) || (!isset($_GET['code']) && !isset($_GET['error']))) {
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
        try {
            $this->linking->complete(get_current_user_id(), $query);
        } catch (\Throwable $failure) {
            $this->keepNotice(['type' => 'error', 'message' => Messages::of($failure)]);
        }
        $this->backToThePage();
    }

    /**
     * The state of the site at Delta-QA, for the script of the page: whether its first verification is done.
     */
    public function status(): void
    {
        if (!current_user_can(self::CAPABILITY)) {
            wp_send_json_error(null, 403);
        }
        check_ajax_referer(self::STATUS_ACTION);
        try {
            $site = $this->linking->readSite();
        } catch (\Throwable $failure) {
            wp_send_json_error(['message' => Messages::of($failure)]);
        }
        $this->judgement->remember($site);
        $boxes = ['autoVerify' => $site->autoVerify->toJson()];
        if ($site->lastVerification !== null) {
            $pending = $site->lastVerification->pendingPages;
            wp_send_json_success($boxes + [
                'state' => 'verified',
                'message' => $pending === 0
                    ? __('Nothing to review. Delta-QA has screenshots of your pages: the next check compares your pages with them.', 'delta-qa')
                    : sprintf(
                        /* translators: %d: the number of pages that changed */
                        _n('%d page changed at the latest check and waits for your review.', '%d pages changed at the latest check and wait for your review.', $pending, 'delta-qa'),
                        $pending,
                    ),
                'link' => $this->campaign->link($site->lastVerification->url, Campaign::SEE_VERIFICATION),
                'linkLabel' => $pending === 0 ? __('See the latest check', 'delta-qa') : __('Review the changes', 'delta-qa'),
                'photo' => add_query_arg(
                    ['action' => self::PHOTO_ACTION, '_wpnonce' => wp_create_nonce(self::PHOTO_ACTION)],
                    admin_url('admin-ajax.php'),
                ),
                'photoLabel' => __('The latest screenshot of your home page', 'delta-qa'),
            ]);
        }
        if ($site->lastFailedVerification !== null) {
            wp_send_json_success($boxes + [
                'state' => 'failed',
                'message' => $site->lastFailedVerification->ticket === null
                    ? __('The latest check could not finish. Choose "Check now" to run it again.', 'delta-qa')
                    : sprintf(
                        /* translators: %s: the reference the support asks for */
                        __('The latest check could not finish. Choose "Check now" to run it again. If it fails again, write to support@delta-qa.com with this reference: %s', 'delta-qa'),
                        $site->lastFailedVerification->ticket,
                    ),
                'link' => $this->campaign->link($this->sitesUrl(), Campaign::SEE_FAILED_VERIFICATION),
                'linkLabel' => __('See in Delta-QA', 'delta-qa'),
            ]);
        }
        wp_send_json_success($boxes + ['state' => 'verifying', 'message' => __('Delta-QA is taking screenshots of your pages… It takes a few minutes, and you can leave this page.', 'delta-qa')]);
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
     * @return array{type: 'success'|'error', message: string} what the page says once the boxes are written, or
     *                                                          why they are not
     */
    public function savedAutoVerify(array $ticked): array
    {
        try {
            $this->linking->setAutoVerify(new AutoVerify(in_array('core', $ticked, true), in_array('extensions', $ticked, true), in_array('theme', $ticked, true)));
        } catch (\Throwable $failure) {
            return ['type' => 'error', 'message' => Messages::of($failure)];
        }

        return ['type' => 'success', 'message' => __('Settings saved.', 'delta-qa')];
    }

    /**
     * « Check now »: Delta-QA verifies this site, whatever its boxes.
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
     * @return array{type: 'success'|'error', message: string} what the page says once the verification is launched,
     *                                                          or why it is not
     */
    public function verifiedNow(): array
    {
        try {
            $this->linking->verifyNow();
        } catch (\Throwable $failure) {
            return ['type' => 'error', 'message' => Messages::of($failure)];
        }
        // The verification covers an update that could not be said.
        UpdateDelivery::forgetFailure();

        return ['type' => 'success', 'message' => __('Check started: Delta-QA is taking screenshots of your pages. The result appears here and in Delta-QA in a few minutes.', 'delta-qa')];
    }

    /**
     * The latest photo of the home page, for the script of the page: the image itself, or the sentence that says
     * why there is none.
     */
    public function photo(): void
    {
        if (!current_user_can(self::CAPABILITY)) {
            wp_die(esc_html__('Only an administrator of this site can see its screenshots. Sign in with an administrator account, or ask an administrator of the site.', 'delta-qa'), 403);
        }
        check_ajax_referer(self::PHOTO_ACTION);
        $response = $this->photoResponse();
        status_header($response['status']);
        header('Content-Type: ' . $response['type']);
        header('X-Content-Type-Options: nosniff');
        header('Content-Security-Policy: sandbox; default-src \'none\'');
        header('Cache-Control: private, max-age=60');
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a JPEG checked by its type, or a plain text sentence, both sent with nosniff.
        echo $response['body'];
        exit;
    }

    /**
     * @return array{status: int, type: string, body: string} what {@see photo()} answers
     */
    public function photoResponse(): array
    {
        try {
            $photo = $this->linking->homePhoto();
        } catch (SitePhotoNotFoundException) {
            return ['status' => 404, 'type' => 'text/plain; charset=utf-8', 'body' => __('No screenshot of your home page yet.', 'delta-qa')];
        } catch (\Throwable $failure) {
            return ['status' => 502, 'type' => 'text/plain; charset=utf-8', 'body' => Messages::of($failure)];
        }

        return ['status' => 200, 'type' => $photo->contentType, 'body' => $photo->bytes];
    }

    public function enqueue(string $hook): void
    {
        if ($hook !== 'toplevel_page_' . Linking::PAGE) {
            return;
        }
        $base = plugin_dir_url($this->pluginFile);
        wp_enqueue_style('delta-qa-admin', $base . 'assets/admin.css', [], $this->version);
        wp_enqueue_script('delta-qa-admin', $base . 'assets/admin.js', [], $this->version, ['in_footer' => true]);
        wp_localize_script('delta-qa-admin', 'deltaQaAdmin', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'statusAction' => self::STATUS_ACTION,
            'statusNonce' => wp_create_nonce(self::STATUS_ACTION),
            'unreachable' => __('Delta-QA could not be reached. Your site is not affected: try again in a few minutes.', 'delta-qa'),
            'boxes' => self::boxes(),
            /* translators: %s: the updates that start a check, « WordPress, Plugins, Theme » */
            'autoVerifyOn' => __('Your site is checked after updates of: %s.', 'delta-qa'),
            'autoVerifyOff' => __('Automatic checks are off. You can still use "Check now".', 'delta-qa'),
        ]);
    }

    public function render(): void
    {
        if (!current_user_can(self::CAPABILITY)) {
            return;
        }
        $done = isset($_GET[self::DONE_PARAMETER]); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only says the window may close itself.
        // The page the window comes back to leaves at once: the notice waits for the page that stays.
        $notice = $done ? null : $this->takeNotice();
        $site = $this->linking->linkedSite();
        echo '<div class="wrap delta-qa"' . ($done ? ' data-delta-qa-done="1"' : '') . '>';
        echo '<h1>' . esc_html__('Delta-QA', 'delta-qa') . '</h1>';
        if ($notice !== null) {
            echo '<div class="notice notice-' . esc_attr($notice['type']) . ' inline"><p>' . esc_html($notice['message']) . '</p></div>';
        }
        if ($site === null && Linking::unlinkedByDeltaQa()) {
            echo '<div class="notice notice-warning inline"><p>'
                . esc_html__('This site was removed from Delta-QA, so it is no longer checked. Choose "Connect to Delta-QA" to add it back.', 'delta-qa')
                . '</p></div>';
        }
        if ($site === null) {
            $this->renderConnect();
        } else {
            $this->renderLinked($site['url']);
        }
        echo '</div>';
    }

    private function renderConnect(): void
    {
        echo '<div class="notice notice-info inline"><p>'
            . esc_html__('After each update, Delta-QA takes screenshots of the main pages of this site and shows you what changed.', 'delta-qa') . '</p></div>';
        echo '<div class="card delta-qa__box">';
        echo '<h2>' . esc_html__('Connect this site to Delta-QA', 'delta-qa') . '</h2>';
        echo '<p>' . esc_html__('A window opens: sign in, or create your free account. No key to copy.', 'delta-qa') . '</p>';
        if (ReturnAddressPolicy::accepts(Linking::returnAddress())) {
            $connect = wp_nonce_url(admin_url('admin-post.php?action=' . self::CONNECT_ACTION), self::CONNECT_ACTION);
            echo '<p><a class="button button-primary" data-delta-qa-connect href="' . esc_url($connect) . '">'
                . esc_html__('Connect to Delta-QA', 'delta-qa') . '</a></p>';
        } else {
            echo '<p class="delta-qa__refused">' . esc_html(ReturnAddressPolicy::refusal()) . '</p>';
        }
        echo '</div>';
    }

    private function renderLinked(string $url): void
    {
        echo '<div class="notice notice-success inline"><p>'
            . sprintf(
                /* translators: %s: the address of the site */
                esc_html__('This site is connected to Delta-QA: %s.', 'delta-qa'),
                '<b>' . esc_html((string) wp_parse_url($url, PHP_URL_HOST)) . '</b>',
            )
            . ' <a href="' . esc_url($this->campaign->link($this->sitesUrl(), Campaign::SEE_SITE)) . '" target="_blank" rel="noopener">'
            . esc_html__('See in Delta-QA', 'delta-qa') . '</a></p></div>';
        $failure = UpdateDelivery::failure();
        if ($failure !== null) {
            echo '<div class="notice notice-error inline"><p>' . esc_html($failure) . '</p></div>';
        }
        echo '<p class="delta-qa__status" data-delta-qa-status aria-live="polite"><span class="spinner is-active"></span></p>';
        $this->renderSettings();
    }

    /**
     * The updates that launch a verification — one box each, ticked until Delta-QA says how they are —, and
     * « Check now ». The boxes are read once the page is shown ({@see status()}): until then they wait, disabled.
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
     * @return array{core: string, extensions: string, theme: string} each box, by the updates it names
     */
    private static function boxes(): array
    {
        return [
            'core' => __('WordPress', 'delta-qa'),
            'extensions' => __('Plugins', 'delta-qa'),
            'theme' => __('Theme', 'delta-qa'),
        ];
    }

    private function sitesUrl(): string
    {
        return rtrim($this->appUrl, '/') . '/sites';
    }

    /**
     * @param array{type: 'success'|'error', message: string} $notice
     */
    private function keepNotice(array $notice): void
    {
        set_transient(self::NOTICE_TRANSIENT . get_current_user_id(), $notice, Linking::PENDING_SECONDS);
    }

    /**
     * @return array{type: string, message: string}|null
     */
    private function takeNotice(): ?array
    {
        $key = self::NOTICE_TRANSIENT . get_current_user_id();
        $notice = get_transient($key);
        delete_transient($key);
        if (!is_array($notice) || !in_array($notice['type'] ?? null, ['success', 'error'], true) || !is_string($notice['message'] ?? null)) {
            return null;
        }

        return ['type' => $notice['type'], 'message' => $notice['message']];
    }

    /**
     * Back to the page of the plugin, which says what was done.
     */
    private function toThePage(): never
    {
        wp_safe_redirect(Linking::returnAddress());
        exit;
    }

    /**
     * Leaves the address that carried the answer for the page of the plugin, which closes the window it opens in.
     */
    private function backToThePage(): never
    {
        wp_safe_redirect(Linking::returnAddress() . '&' . self::DONE_PARAMETER . '=1');
        exit;
    }
}
