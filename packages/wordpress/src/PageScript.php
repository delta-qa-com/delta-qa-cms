<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress;

use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Campaign;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Exception\DeltaQaException;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Exception\SitePhotoNotFoundException;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Extension;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Failure\FailureKind;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Link\CheckStatus;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Model\Photo;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Model\Site;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Model\Verification;

/**
 * The script of the page of the plugin, and what it asks this admin once the page is shown: the state of the site at
 * Delta-QA, the latest photo of its home page. The server of the site reads both: the access to Delta-QA never reaches
 * the browser.
 */
final class PageScript
{
    public const STATUS_ACTION = 'delta_qa_status';

    public const PHOTO_ACTION = 'delta_qa_photo';

    /** The photo of a check never changes, and its address names the check: the browser keeps it. */
    private const PHOTO_KEPT_SECONDS = 604800;

    /**
     * @param \Closure(): Extension $extension
     */
    public function __construct(
        private readonly \Closure $extension,
        private readonly Campaign $campaign,
        private readonly string $appUrl,
        private readonly string $pluginFile,
        private readonly string $version,
    ) {
    }

    public function register(): void
    {
        add_action('admin_enqueue_scripts', [$this, 'enqueue']);
        add_action('wp_ajax_' . self::STATUS_ACTION, [$this, 'status']);
        add_action('wp_ajax_' . self::PHOTO_ACTION, [$this, 'photo']);
    }

    public function enqueue(string $hook): void
    {
        if ($hook !== 'toplevel_page_' . AdminPage::SLUG) {
            return;
        }
        $base = plugin_dir_url($this->pluginFile);
        wp_enqueue_style('delta-qa-admin', $base . 'assets/admin.css', [], $this->version);
        wp_enqueue_script('delta-qa-admin', $base . 'assets/admin.js', [], $this->version, ['in_footer' => true]);
        wp_localize_script('delta-qa-admin', 'deltaQaAdmin', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'statusAction' => self::STATUS_ACTION,
            'statusNonce' => wp_create_nonce(self::STATUS_ACTION),
            'unread' => __('The state of your site could not be read. Reload this page.', 'delta-qa'),
            'boxes' => AdminPage::boxes(),
            /* translators: %s: the updates that start a check, « WordPress, Plugins, Theme » */
            'autoVerifyOn' => __('Your site is checked after updates of: %s.', 'delta-qa'),
            'autoVerifyOff' => __('Automatic checks are off. You can still use "Check now".', 'delta-qa'),
        ]);
    }

    public function status(): void
    {
        if (!current_user_can(AdminPage::CAPABILITY)) {
            wp_send_json_error(null, 403);
        }
        check_ajax_referer(self::STATUS_ACTION);
        try {
            $site = ($this->extension)()->link->readSite();
        } catch (\Throwable $failure) {
            wp_send_json_error(self::unread($failure));
        }
        wp_send_json_success($this->read($site));
    }

    public function photo(): void
    {
        if (!current_user_can(AdminPage::CAPABILITY)) {
            wp_die(esc_html__('Only an administrator of this site can see its screenshots. Sign in with an administrator account, or ask an administrator of the site.', 'delta-qa'), 403);
        }
        check_ajax_referer(self::PHOTO_ACTION);
        $answer = $this->photoAnswer();
        status_header($answer['status']);
        header('Content-Type: ' . $answer['type']);
        header('X-Content-Type-Options: nosniff');
        header('Content-Security-Policy: sandbox; default-src \'none\'');
        header('Cache-Control: ' . $answer['cache']);
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a JPEG, or a sentence in plain text, both sent with nosniff.
        echo $answer['body'];
        exit;
    }

    /**
     * @return array{status: int, type: string, cache: string, body: string} the photo, or the sentence that says why
     *                                                                        there is none
     */
    public function photoAnswer(): array
    {
        try {
            $photo = ($this->extension)()->link->homePhoto();
        } catch (SitePhotoNotFoundException) {
            return self::noPhoto(404, __('No screenshot of your home page yet.', 'delta-qa'));
        } catch (\Throwable $failure) {
            return self::noPhoto(502, Messages::of($failure));
        }

        return ['status' => 200, 'type' => Photo::TYPE, 'cache' => 'private, max-age=' . self::PHOTO_KEPT_SECONDS, 'body' => $photo->bytes];
    }

    /**
     * @return array{status: int, type: string, cache: string, body: string}
     */
    private static function noPhoto(int $status, string $sentence): array
    {
        return ['status' => $status, 'type' => 'text/plain; charset=utf-8', 'cache' => 'no-store', 'body' => $sentence];
    }

    /**
     * Why the state could not be read. An access Delta-QA refuses is given back by another connection; a site no longer
     * linked shows why once the page is loaded again.
     *
     * @return array<string, string|bool>
     */
    private static function unread(\Throwable $failure): array
    {
        $kind = $failure instanceof DeltaQaException ? $failure->kind() : null;

        return [
            'message' => Messages::of($failure),
            'unlinked' => $kind === FailureKind::Unlinked,
        ] + ($kind !== FailureKind::AccessRefused ? [] : [
            'link' => AdminPage::connectAddress(),
            'linkLabel' => __('Connect to Delta-QA', 'delta-qa'),
            'connects' => true,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function read(Site $site): array
    {
        $status = ($this->extension)()->link->statusOf($site);
        $last = $site->lastVerification;
        $failed = $site->lastFailedVerification;

        return [
            'state' => $status->value,
            'autoVerify' => $site->autoVerify->toJson(),
        ] + match (true) {
            $status === CheckStatus::UnderWay => [
                'message' => __('Delta-QA is taking screenshots of your pages… It takes a few minutes, and you can leave this page.', 'delta-qa'),
            ],
            $status === CheckStatus::Failed && $failed !== null => [
                'message' => Messages::failedCheck($failed->code, $failed->ticket),
                'link' => $this->campaign->link(rtrim($this->appUrl, '/') . '/sites', Campaign::SEE_FAILED_VERIFICATION),
                'linkLabel' => __('See in Delta-QA', 'delta-qa'),
            ],
            $last !== null => $this->finished($last),
            default => [
                'message' => __('This site has not been checked yet. Choose "Check now" to take its first screenshots.', 'delta-qa'),
            ],
        } + ($last === null ? [] : [
            'photo' => self::photoAddress($last),
            'photoLabel' => __('The latest screenshot of your home page', 'delta-qa'),
        ]);
    }

    /**
     * @return array{message: string, link: string, linkLabel: string}
     */
    private function finished(Verification $last): array
    {
        $changed = $last->pendingPages;

        return [
            'message' => Messages::said(
                $changed === 0
                    ? __('Nothing to review. The next check compares your pages again.', 'delta-qa')
                    : sprintf(
                        /* translators: %d: the number of pages that changed */
                        _n('%d page changed at the latest check and waits for your review.', '%d pages changed at the latest check and wait for your review.', $changed, 'delta-qa'),
                        $changed,
                    ),
                sprintf(
                    /* translators: %s: the date and the time of the latest check */
                    __('Latest check: %s.', 'delta-qa'),
                    wp_date(self::format('date_format') . ' ' . self::format('time_format'), $last->completedAt->getTimestamp()),
                ),
            ),
            'link' => $this->campaign->link($last->url, Campaign::SEE_VERIFICATION),
            'linkLabel' => $changed === 0 ? __('See the latest check', 'delta-qa') : __('Review the changes', 'delta-qa'),
        ];
    }

    /**
     * @param 'date_format'|'time_format' $option
     */
    private static function format(string $option): string
    {
        $format = get_option($option);

        return is_string($format) ? $format : '';
    }

    private static function photoAddress(Verification $check): string
    {
        return add_query_arg(
            ['action' => self::PHOTO_ACTION, 'check' => rawurlencode($check->id), '_wpnonce' => wp_create_nonce(self::PHOTO_ACTION)],
            admin_url('admin-ajax.php'),
        );
    }
}
