<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress;

use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Campaign;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Extension;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Link\Judgement;

/**
 * Says in the admin that the last check of the site waits for the person's judgement: a yellow notice on every page of
 * the admin, a « 1 » on the black bar and on the menu of the plugin.
 *
 * No page of the admin calls Delta-QA: the pages say what was read last, and plan one read by WP-Cron, which WordPress
 * runs once the page is sent, when that is older than {@see FRESH_SECONDS}. The notice so shows at most two minutes and
 * one page late, and leaves as late once the judgement is given in Delta-QA.
 */
final class PendingJudgement
{
    /** Present while the state read last is fresh. */
    private const FRESH_TRANSIENT = 'delta_qa_fresh';

    private const FRESH_SECONDS = 120;

    /**
     * @param \Closure(): Extension $extension
     */
    public function __construct(
        private readonly \Closure $extension,
        private readonly Campaign $campaign,
    ) {
    }

    /**
     * The read by WP-Cron, which runs outside the admin.
     */
    public function register(): void
    {
        DeferredTask::ReadSite->runs($this->read(...));
    }

    /**
     * What the admin shows.
     */
    public function registerScreens(): void
    {
        // Planned on `init`, the read leaves with the WP-Cron run of the same request.
        add_action('init', [$this, 'readIfStale']);
        add_action('admin_notices', [$this, 'notice']);
        add_action('network_admin_notices', [$this, 'notice']);
        add_action('admin_bar_menu', [$this, 'adminBar'], 100);
        add_action('admin_enqueue_scripts', [$this, 'style']);
    }

    public static function forget(): void
    {
        delete_transient(self::FRESH_TRANSIENT);
    }

    /**
     * The page of the plugin reads the site itself, once shown; what a script asks shows no notice.
     */
    public function readIfStale(): void
    {
        if (wp_doing_ajax() || AdminPage::isRequested() || !$this->concernsThisPerson() || get_transient(self::FRESH_TRANSIENT) !== false) {
            return;
        }
        set_transient(self::FRESH_TRANSIENT, 1, self::FRESH_SECONDS);
        DeferredTask::ReadSite->planIn(0);
    }

    /**
     * The yellow notice, on every page of the admin but the one of the plugin, that says it itself.
     */
    public function notice(): void
    {
        $judgement = AdminPage::isRequested() ? null : $this->shown();
        if ($judgement !== null) {
            wp_admin_notice(
                esc_html(self::sentence($judgement)) . ' <a href="' . esc_url($this->campaign->link($judgement->url, Campaign::NOTICE))
                    . '" target="_blank" rel="noopener">' . esc_html__('Review the changes', 'delta-qa') . '</a>',
                ['type' => 'warning'],
            );
        }
    }

    /**
     * The black bar: the plugin, with its « 1 » while a check waits for a judgement — in the markup of the counter of
     * comments of WordPress, drawn as a badge by {@see style()}.
     */
    public function adminBar(\WP_Admin_Bar $bar): void
    {
        if (!$this->concernsThisPerson()) {
            return;
        }
        $title = esc_html__('Delta-QA', 'delta-qa');
        if ($this->shown() !== null) {
            $title .= ' <span class="ab-label awaiting-mod pending-count count-1" aria-hidden="true">1</span>' . self::spoken();
        }
        $bar->add_node(['id' => 'delta-qa', 'title' => $title, 'href' => AdminPage::address()]);
    }

    /**
     * The « 1 » of the black bar as a round badge, that WordPress does not draw there: in the colour of the admin colour
     * scheme of the person; in the red of its counters where WordPress gives none, as 6.5 does in the admin.
     */
    public function style(): void
    {
        if ($this->shown() === null || !is_admin_bar_showing()) {
            return;
        }
        wp_add_inline_style(
            'admin-bar',
            // More precise than the rules of the colour schemes for the labels of this bar, loaded after this one.
            '#wpadminbar #wp-toolbar #wp-admin-bar-delta-qa span.awaiting-mod{display:inline-block;box-sizing:border-box;min-width:18px;'
            . 'height:18px;margin:0 0 0 4px;padding:0 5px;border-radius:9px;'
            . 'background:var(--wp-admin-theme-color,#d63638);color:#fff;font-size:11px;'
            . 'font-weight:600;line-height:1.6;text-align:center;vertical-align:middle}',
        );
    }

    /**
     * @return string the name of the plugin in the menu, with its « 1 » while a check waits for a judgement, in the
     *                markup of the counters of the menu of WordPress
     */
    public function menuTitle(): string
    {
        $title = esc_html__('Delta-QA', 'delta-qa');

        return $this->shown() === null
            ? $title
            : $title . ' <span class="awaiting-mod count-1"><span class="pending-count" aria-hidden="true">1</span>' . self::spoken() . '</span>';
    }

    /**
     * @return string « Delta-QA: a page changed after WooCommerce 9.5. … »
     */
    public static function sentence(Judgement $judgement): string
    {
        $pages = $judgement->pages;
        $updates = Messages::named($judgement->names, $judgement->more);
        if ($updates === '') {
            $changed = $pages === 1
                ? __('Delta-QA: a page changed at the latest check.', 'delta-qa')
                : sprintf(
                    /* translators: %d: the number of pages that changed, two or more */
                    _n('Delta-QA: %d page changed at the latest check.', 'Delta-QA: %d pages changed at the latest check.', $pages, 'delta-qa'),
                    $pages,
                );
        } else {
            $changed = $pages === 1
                ? sprintf(
                    /* translators: %s: the updates, each by its new version: « WooCommerce 9.5, Yoast SEO 24.1 » */
                    __('Delta-QA: a page changed after %s.', 'delta-qa'),
                    $updates,
                )
                : sprintf(
                    /* translators: 1: the number of pages that changed, two or more; 2: the updates, each by its new version: « WooCommerce 9.5, Yoast SEO 24.1 » */
                    _n('Delta-QA: %1$d page changed after %2$s.', 'Delta-QA: %1$d pages changed after %2$s.', $pages, 'delta-qa'),
                    $pages,
                    $updates,
                );
        }

        return Messages::said($changed, __('Review the change: an enhancement, or a regression?', 'delta-qa'));
    }

    /**
     * @return string what a screen reader says in place of the « 1 »
     */
    private static function spoken(): string
    {
        return '<span class="screen-reader-text">' . esc_html__('A check is waiting for your review.', 'delta-qa') . '</span>';
    }

    private function read(): void
    {
        ($this->extension)()->link->refresh();
    }

    /**
     * @return Judgement|null what this person is asked to judge
     */
    private function shown(): ?Judgement
    {
        return current_user_can(AdminPage::CAPABILITY) ? ($this->extension)()->link->judgement() : null;
    }

    private function concernsThisPerson(): bool
    {
        return current_user_can(AdminPage::CAPABILITY) && ($this->extension)()->link->linked() !== null;
    }
}
