<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress;

use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Campaign;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Exception\ApiException;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Exception\DeltaQaException;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Exception\SiteNotFoundException;
use DeltaQa\WordPress\Vendor\DeltaQa\Cms\Core\Model\Site;

/**
 * Says in the admin that the last verification of the site waits for the person's judgement: a yellow notice on
 * every page of the admin, a « 1 » on the black bar and on the menu of the plugin.
 *
 * No page of the admin ever calls Delta-QA: the pages read the state kept in an option. When the state is older
 * than {@see FRESH_SECONDS} — a transient says it is fresh —, the page plans one read by WP-Cron, which WordPress
 * runs after the page is sent. The page of the plugin, which reads the site anyway, keeps what it read. The notice
 * so shows at most two minutes and one page late, and leaves as late once the judgement is given in Delta-QA.
 * Delta-QA out of reach, the state read before stays and the failure is written in the error log.
 */
final class PendingJudgement
{
    /** The WP-Cron event that reads the state of the site at Delta-QA. */
    public const HOOK = 'delta_qa_read_judgement';

    /** The last verification, while it waits for a judgement; absent otherwise. */
    public const OPTION = 'delta_qa_judgement';

    /** Present while the state is fresh. */
    public const FRESH_TRANSIENT = 'delta_qa_judgement_fresh';

    public const FRESH_SECONDS = 120;

    /**
     * @param \Closure(string): void $report writes a sentence in the error log of the site
     */
    public function __construct(
        private readonly Linking $linking,
        private readonly Campaign $campaign,
        private readonly \Closure $report,
    ) {
    }

    /**
     * The read by WP-Cron, which runs outside the admin.
     */
    public function register(): void
    {
        add_action(self::HOOK, [$this, 'refresh']);
    }

    /**
     * What the admin shows.
     */
    public function registerScreens(): void
    {
        // Planned on `init`, the read leaves with the WP-Cron run of the same request.
        add_action('init', [$this, 'refreshIfStale']);
        add_action('admin_notices', [$this, 'notice']);
        add_action('admin_bar_menu', [$this, 'adminBar'], 100);
        add_action('admin_enqueue_scripts', [$this, 'style']);
    }

    /**
     * Plans a read by WP-Cron when the state is no longer fresh: never a call to Delta-QA while a page loads.
     */
    public function refreshIfStale(): void
    {
        if (!$this->concernsThisPerson() || get_transient(self::FRESH_TRANSIENT) !== false) {
            return;
        }
        set_transient(self::FRESH_TRANSIENT, 1, self::FRESH_SECONDS);
        $planned = wp_schedule_single_event(time(), self::HOOK, [], true);
        // The read already planned and not yet run is the same read.
        if ($planned instanceof \WP_Error && $planned->get_error_code() !== 'duplicate_event') {
            ($this->report)('Delta-QA: WP-Cron refused the read of the last verification: ' . $planned->get_error_code());
        }
    }

    /**
     * The WP-Cron event: reads the site at Delta-QA and keeps whether its last verification waits for a judgement.
     */
    public function refresh(): void
    {
        try {
            $site = $this->linking->readSite();
        } catch (SiteNotFoundException | SiteNotLinkedException) {
            // The site is no longer linked: the page of the plugin says it, the admin says nothing more.
            delete_option(self::OPTION);

            return;
        } catch (DeltaQaException $failure) {
            ($this->report)(sprintf(
                'Delta-QA: the last verification was not read (%s%s); the admin shows the state read before.',
                (new \ReflectionClass($failure))->getShortName(),
                $failure instanceof ApiException ? ', ' . $failure->errorCode . ', ticket ' . $failure->ticket : '',
            ));

            return;
        }
        $this->remember($site);
    }

    /**
     * Keeps the state of the site just read at Delta-QA.
     */
    public function remember(Site $site): void
    {
        set_transient(self::FRESH_TRANSIENT, 1, self::FRESH_SECONDS);
        $last = $site->lastVerification;
        if ($last === null || !$last->isPending()) {
            delete_option(self::OPTION);

            return;
        }
        update_option(self::OPTION, ['pages' => $last->pendingPages, 'launches' => $last->launches, 'url' => $last->url], true);
    }

    /**
     * The yellow notice, on every page of the admin.
     */
    public function notice(): void
    {
        $state = $this->shown();
        if ($state === null) {
            return;
        }
        echo '<div class="notice notice-warning"><p>' . esc_html(self::sentence($state))
            . ' <a href="' . esc_url($this->campaign->link($state['url'], Campaign::NOTICE)) . '" target="_blank" rel="noopener">'
            . esc_html__('See the verification', 'delta-qa') . '</a></p></div>';
    }

    /**
     * The black bar: the plugin, linked, with its « 1 » while a verification waits for a judgement — in the markup of
     * the counter of comments of WordPress, drawn as a badge by {@see style()}.
     */
    public function adminBar(\WP_Admin_Bar $bar): void
    {
        if (!$this->concernsThisPerson()) {
            return;
        }
        $title = esc_html__('Delta-QA', 'delta-qa');
        if (self::state() !== null) {
            $title .= ' <span class="ab-label awaiting-mod pending-count count-1" aria-hidden="true">1</span>'
                . '<span class="screen-reader-text">'
                . esc_html__('A verification waits for your judgement.', 'delta-qa') . '</span>';
        }
        $bar->add_node(['id' => 'delta-qa', 'title' => $title, 'href' => admin_url('admin.php?page=' . Linking::PAGE)]);
    }

    /**
     * The « 1 » of the black bar as a round badge, the shape of the one of the menu, in the colour of the admin colour
     * scheme of the person (`--wp-admin-theme-color`), its text in the colour of the text of the bar: no colour is
     * written here. Added to the stylesheet of the bar, only while a verification waits for a judgement.
     */
    public function style(): void
    {
        if ($this->shown() === null || !is_admin_bar_showing()) {
            return;
        }
        wp_add_inline_style(
            'admin-bar',
            '#wpadminbar #wp-admin-bar-delta-qa .awaiting-mod{display:inline-block;box-sizing:border-box;min-width:18px;'
            . 'height:18px;margin:0 0 0 4px;padding:0 5px;border-radius:9px;background:var(--wp-admin-theme-color);'
            . 'color:inherit;font-size:11px;font-weight:600;line-height:1.6;text-align:center;vertical-align:middle}',
        );
    }

    /**
     * @return string the title of the menu of the plugin, with its « 1 » while a verification waits for a judgement, in
     *                the markup of the counters of the menu of WordPress
     */
    public static function menuTitle(string $title): string
    {
        if (self::state() === null) {
            return $title;
        }

        return $title . ' <span class="awaiting-mod count-1"><span class="pending-count" aria-hidden="true">1</span></span>';
    }

    /**
     * @param array{pages: int, launches: list<string>, url: string} $state
     *
     * @return string « Delta-QA: a page changed after WooCommerce 9.5. It is up to you to say… »
     */
    public static function sentence(array $state): string
    {
        $pages = $state['pages'];
        $updates = self::updates($state['launches']);
        if ($updates === '') {
            $changed = $pages === 1
                ? __('Delta-QA: a page changed at the latest verification.', 'delta-qa')
                : sprintf(
                    /* translators: %d: the number of pages that changed, two or more */
                    _n('Delta-QA: %d page changed at the latest verification.', 'Delta-QA: %d pages changed at the latest verification.', $pages, 'delta-qa'),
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

        return $changed . ' ' . __('It is up to you to say whether it is an evolution or a regression.', 'delta-qa');
    }

    /**
     * @return array{pages: int, launches: list<string>, url: string}|null the last verification, while it waits for
     *                                                                       a judgement
     */
    public static function state(): ?array
    {
        $state = get_option(self::OPTION, null);
        if (
            !is_array($state) || !is_int($state['pages'] ?? null) || !is_string($state['url'] ?? null)
            || !is_array($state['launches'] ?? null) || !array_is_list($state['launches'])
        ) {
            return null;
        }
        $launches = [];
        foreach ($state['launches'] as $launch) {
            if (!is_string($launch)) {
                return null;
            }
            $launches[] = $launch;
        }

        return ['pages' => $state['pages'], 'launches' => $launches, 'url' => $state['url']];
    }

    /**
     * @param list<string> $launches each as the plugin named it: « WooCommerce 9.4 → 9.5, Yoast SEO 24.0 → 24.1 »
     *
     * @return string each update by its new version: « WooCommerce 9.5, Yoast SEO 24.1 »
     */
    private static function updates(array $launches): string
    {
        $named = [];
        foreach ($launches as $launch) {
            $named[] = preg_replace('/ \S* → (\S+)(?=, |$)/u', ' $1', $launch)
                ?? throw new \UnexpectedValueException('The updates of the last verification could not be read');
        }

        return implode(', ', $named);
    }

    /**
     * @return array{pages: int, launches: list<string>, url: string}|null what this person is shown
     */
    private function shown(): ?array
    {
        return $this->concernsThisPerson() ? self::state() : null;
    }

    private function concernsThisPerson(): bool
    {
        return current_user_can(AdminPage::CAPABILITY) && $this->linking->linkedSite() !== null;
    }
}
