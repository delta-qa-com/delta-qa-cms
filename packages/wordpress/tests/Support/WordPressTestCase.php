<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress\Tests\Support;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

/**
 * WordPress in memory, by Brain Monkey: its options, its hooks, its WP-Cron and its files. The site is GoodDeal, at
 * `https://gooddeal.example`; translations and escaping are as they are.
 *
 * @phpstan-type Event array{timestamp: int, hook: string, recurrence: string|null}
 */
abstract class WordPressTestCase extends TestCase
{
    /** @var array<string, mixed> what the database holds, whichever request wrote it */
    protected array $options = ['date_format' => 'Y-m-d', 'time_format' => 'H:i'];

    /** @var array<string, mixed>|null the options WordPress loads all at once, as this request has read them */
    private ?array $loaded = null;

    /** @var array<string, array{0?: mixed}> the others this request has asked for; empty for one that is missing */
    private array $asked = [];

    /** @var array<string, mixed> the options of the network, common to its sites */
    protected array $siteOptions = [];

    /** @var array<string, mixed> */
    protected array $transients = [];

    /** @var array<string, int> when each transient expires; those that never do are absent */
    private array $expiries = [];

    /** @var array<string, bool> */
    protected array $autoloaded = [];

    protected string $home = 'https://gooddeal.example';

    /** The title as WordPress keeps it: escaped for HTML when it is saved. */
    protected string $title = 'GoodDeal, bons plans d&#039;ici &amp; d&#039;ailleurs';

    protected string $siteLocale = 'fr_FR';

    /** The language the person reads the admin in. */
    protected string $userLocale = 'fr_FR';

    protected string $salt = 'the-secret-keys-of-wp-config';

    protected string $timezone = 'Europe/Paris';

    protected bool $inTheAdmin = true;

    protected bool $canManage = true;

    /** The person signed in. */
    protected int $person = 7;

    /** The page of the admin the person comes from. */
    protected string|false $referer = false;

    /** Another site makes the browser of the person send what follows. */
    protected bool $forged = false;

    /**
     * The public types of content, by name: their entries, latest first, by identifier; whether the menus of the site
     * offer them, and whether its search finds them — both when absent.
     *
     * @var array<string, array{label: string, entries: list<int>, inMenus?: bool, searched?: bool}>
     */
    protected array $postTypes = [];

    /** @var array<int, string> the entries a plugin makes a link to somewhere else, by identifier */
    protected array $links = [];

    /**
     * The public taxonomies, by name: their terms, the most used first.
     *
     * @var array<string, array{label: string, terms: list<int>}>
     */
    protected array $taxonomies = [];

    /** @var array<int, string> the status of each entry, `publish` when absent */
    protected array $statuses = [];

    /** @var array<string, array{Name: string, Version: string}> what the files of the plugins say, by file */
    protected array $plugins = [];

    /** @var array{string, string} the theme of the site, and the one it is a child of — itself when it has none */
    protected array $theme = ['storefront-child', 'storefront'];

    /** @var list<Event> WP-Cron */
    protected array $events = [];

    /** @var array<string, list<array{callback: callable, priority: int, arguments: int}>> */
    protected array $hooks = [];

    /** @var array<string, int> how many times each happened in this request */
    private array $happened = [];

    /** @var array<string, array{Name: string, Version: string}>|null what WordPress remembers of them in this request */
    private ?array $pluginsInMemory = null;

    private ?string $switchedTo = null;

    private string $log = '';

    protected function setUp(): void
    {
        parent::setUp();
        Time::starts();
        Monkey\setUp();
        Functions\stubTranslationFunctions();
        Functions\stubEscapeFunctions();
        $this->log = (string) tempnam(sys_get_temp_dir(), 'delta-qa-log');
        $this->hooks();
        $this->optionsAndTransients();
        $this->wpCron();
        $this->person();
        $this->site();
        $this->content();
        $this->software();
        $this->updateWordPress('7.1');
    }

    protected function tearDown(): void
    {
        unlink($this->log);
        self::removeFiles(rtrim(ABSPATH, '/'));
        Monkey\tearDown();
        parent::tearDown();
    }

    public static function removeFiles(string $path): void
    {
        if (is_dir($path)) {
            foreach (array_diff((array) scandir($path), ['.', '..']) as $name) {
                self::removeFiles($path . '/' . $name);
            }
            rmdir($path);
        } elseif (is_file($path)) {
            unlink($path);
        }
    }

    /**
     * WordPress says something happens: what the plugin attached to it runs, in order.
     */
    protected function happens(string $hook, mixed ...$arguments): void
    {
        $this->keepTheLog();
        $this->happened[$hook] = ($this->happened[$hook] ?? 0) + 1;
        $attached = $this->hooks[$hook] ?? [];
        usort($attached, static fn (array $one, array $other): int => $one['priority'] <=> $other['priority']);
        foreach ($attached as $listener) {
            // As do_action(): an action without argument gives an empty one.
            ($listener['callback'])(...array_slice($arguments === [] ? [''] : array_values($arguments), 0, $listener['arguments']));
        }
    }

    /** The error log is read by the test: PHPUnit turns it to a file of its own once the test begins. */
    protected function keepTheLog(): void
    {
        ini_set('error_log', $this->log);
    }

    /** Another request begins: what the one before held in memory is gone. */
    protected function forgetTheRequest(): void
    {
        $this->hooks = $this->happened = $this->asked = [];
        $this->loaded = $this->pluginsInMemory = $this->switchedTo = null;
    }

    /**
     * What another request does while this one goes on: neither sees what the other holds in memory.
     *
     * @param \Closure(): void $does
     */
    protected function meanwhile(\Closure $does): void
    {
        $held = [$this->hooks, $this->happened, $this->asked, $this->loaded, $this->pluginsInMemory, $this->switchedTo];
        $this->forgetTheRequest();
        $does();
        [$this->hooks, $this->happened, $this->asked, $this->loaded, $this->pluginsInMemory, $this->switchedTo] = $held;
    }

    /**
     * What an action of WordPress prints.
     */
    protected function printed(string $hook, mixed ...$arguments): string
    {
        ob_start();
        $this->happens($hook, ...$arguments);

        return (string) ob_get_clean();
    }

    /**
     * WP-Cron runs, once this many seconds have passed: every task due then, a recurring one planned again first.
     */
    protected function cron(int $ahead = 0): void
    {
        Time::passes($ahead);
        $now = Time::now();
        $due = array_filter($this->events, static fn (array $event): bool => $event['timestamp'] <= $now);
        $this->events = array_values(array_udiff($this->events, $due, static fn (array $one, array $other): int => $one <=> $other));
        foreach ($due as $event) {
            if ($event['recurrence'] !== null) {
                $this->events[] = ['timestamp' => $now + 3600] + $event;
            }
            $this->happens($event['hook']);
        }
    }

    /**
     * @return int|null in how many seconds the task is planned, null when it is not
     */
    protected function plannedIn(string $hook): ?int
    {
        foreach ($this->events as $event) {
            if ($event['hook'] === $hook) {
                return max(0, $event['timestamp'] - Time::now());
            }
        }

        return null;
    }

    /**
     * @return list<string> what the plugin wrote in the error log
     */
    protected function logged(): array
    {
        $lines = file($this->log, FILE_IGNORE_NEW_LINES);
        self::assertIsArray($lines);

        return array_values(array_filter($lines, static fn (string $line): bool => str_contains($line, 'Delta-QA: ')));
    }

    /** The files of WordPress say this version; the ones it runs in this request are those of before. */
    protected function updateWordPress(string $version): void
    {
        self::write('wp-includes/version.php', '<?php $wp_version = ' . var_export($version, true) . ';');
    }

    protected function updatePlugin(string $file, string $version): void
    {
        $this->plugins[$file]['Version'] = $version;
    }

    protected function updateTheme(string $slug, string $name, string $version): void
    {
        self::write('wp-content/themes/' . $slug . '/style.css', "/*\nTheme Name: " . $name . "\nVersion: " . $version . "\n*/\n");
    }

    private static function write(string $file, string $content): void
    {
        $path = ABSPATH . $file;
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0777, true);
        }
        file_put_contents($path, $content);
    }

    private function hooks(): void
    {
        $attach = function (string $hook, callable $callback, int $priority = 10, int $arguments = 1): bool {
            $this->hooks[$hook][] = ['callback' => $callback, 'priority' => $priority, 'arguments' => $arguments];

            return true;
        };
        Functions\when('add_action')->alias($attach);
        Functions\when('add_filter')->alias($attach);
        Functions\when('did_action')->alias(fn (string $hook): int => $this->happened[$hook] ?? 0);
        Functions\when('register_deactivation_hook')->alias(function (string $file, callable $callback): void {
            $this->hooks['deactivate_' . $file][] = ['callback' => $callback, 'priority' => 10, 'arguments' => 1];
        });
    }

    private function optionsAndTransients(): void
    {
        Functions\when('get_option')->alias(fn (string $name, mixed $default = false): mixed
            => $name === 'home' ? $this->home : ($this->option($name)[0] ?? $default));
        Functions\when('update_option')->alias(function (string $name, mixed $value, ?bool $autoload = null): bool {
            $read = $this->option($name);
            if ($read !== [] && ($read[0] === self::stored($value) || !array_key_exists($name, $this->options))) {
                // What this request has read is the same already, or its row is gone: WordPress writes nothing.
                return false;
            }
            $this->options[$name] = self::stored($value);
            $this->autoloaded[$name] = $autoload ?? true;
            unset($this->loaded[$name]);
            $this->asked[$name] = [$this->options[$name]];

            return true;
        });
        Functions\when('delete_option')->alias(function (string $name): bool {
            if (!array_key_exists($name, $this->options)) {
                // Another request has deleted it: WordPress leaves what this one has read.
                return false;
            }
            unset($this->options[$name], $this->loaded[$name]);
            $this->asked[$name] = [];

            return true;
        });
        Functions\when('get_site_option')->alias(fn (string $name, mixed $default = false): mixed => $this->siteOptions[$name] ?? $default);
        Functions\when('update_site_option')->alias(function (string $name, mixed $value): bool {
            $this->siteOptions[$name] = self::stored($value);

            return true;
        });
        Functions\when('delete_site_option')->alias(function (string $name): bool {
            unset($this->siteOptions[$name]);

            return true;
        });
        Functions\when('set_transient')->alias(function (string $name, mixed $value, int $expiration = 0): bool {
            $this->transients[$name] = self::stored($value);
            unset($this->expiries[$name]);
            if ($expiration > 0) {
                $this->expiries[$name] = Time::now() + $expiration;
            }

            return true;
        });
        Functions\when('get_transient')->alias(function (string $name): mixed {
            if (($this->expiries[$name] ?? PHP_INT_MAX) < Time::now()) {
                unset($this->transients[$name], $this->expiries[$name]);
            }

            return $this->transients[$name] ?? false;
        });
        Functions\when('delete_transient')->alias(function (string $name): bool {
            unset($this->transients[$name]);

            return true;
        });
        $forget = function (string $key, string $group): bool {
            if ($group === 'options') {
                $this->loaded = $key === 'alloptions' ? null : $this->loaded;
                // The options found absent are in a list of their own.
                if ($key === 'notoptions') {
                    $this->asked = array_filter($this->asked);
                } elseif (($this->asked[$key] ?? []) !== []) {
                    unset($this->asked[$key]);
                }
            } elseif ($key === 'plugins' && $group === 'plugins') {
                $this->pluginsInMemory = null;
            }

            return true;
        };
        Functions\when('wp_cache_delete')->alias($forget);
        Functions\when('wp_cache_delete_multiple')->alias(static function (array $keys, string $group) use ($forget): void {
            foreach ($keys as $key) {
                self::assertIsString($key);
                $forget($key, $group);
            }
        });
    }

    /**
     * An option as WordPress reads it: once by request, with all those it loads at once, or on its own.
     *
     * @return array{0?: mixed} empty when this request found none
     */
    private function option(string $name): array
    {
        $this->loaded ??= array_filter($this->options, fn (string $name): bool => $this->autoloaded[$name] ?? true, ARRAY_FILTER_USE_KEY);
        if (array_key_exists($name, $this->loaded)) {
            return [$this->loaded[$name]];
        }

        return $this->asked[$name] ??= array_key_exists($name, $this->options) ? [$this->options[$name]] : [];
    }

    /**
     * What the next request reads in the database: a number and a boolean come back as text.
     */
    private static function stored(mixed $value): mixed
    {
        return is_scalar($value) ? (string) $value : $value;
    }

    private function wpCron(): void
    {
        $plan = function (int $timestamp, ?string $recurrence, string $hook): bool|\WP_Error {
            foreach ($this->events as $event) {
                if ($event['hook'] === $hook && abs($event['timestamp'] - $timestamp) < 600) {
                    return new \WP_Error('duplicate_event', 'A duplicate event already exists.');
                }
            }
            $this->events[] = ['timestamp' => $timestamp, 'hook' => $hook, 'recurrence' => $recurrence];

            return true;
        };
        Functions\when('wp_schedule_single_event')->alias(static fn (int $timestamp, string $hook): bool|\WP_Error => $plan($timestamp, null, $hook));
        Functions\when('wp_schedule_event')->alias(static fn (int $timestamp, string $recurrence, string $hook): bool|\WP_Error => $plan($timestamp, $recurrence, $hook));
        Functions\when('wp_next_scheduled')->alias(function (string $hook): int|false {
            foreach ($this->events as $event) {
                if ($event['hook'] === $hook) {
                    return $event['timestamp'];
                }
            }

            return false;
        });
        Functions\when('wp_clear_scheduled_hook')->alias(function (string $hook): int {
            $before = count($this->events);
            $this->events = array_values(array_filter($this->events, static fn (array $event): bool => $event['hook'] !== $hook));

            return $before - count($this->events);
        });
    }

    private function person(): void
    {
        Functions\when('is_admin')->alias(fn (): bool => $this->inTheAdmin);
        Functions\when('wp_doing_ajax')->justReturn(false);
        Functions\when('current_user_can')->alias(fn (string $capability): bool => $capability === 'manage_options' && $this->canManage);
        Functions\when('get_current_user_id')->alias(fn (): int => $this->person);
        Functions\when('wp_get_referer')->alias(fn (): string|false => $this->referer);
        Functions\when('wp_create_nonce')->alias(static fn (string $action): string => 'nonce-of-' . $action);
        Functions\when('wp_nonce_field')->alias(static function (string $action): void {
            echo '<input type="hidden" name="_wpnonce" value="nonce-of-' . $action . '">';
        });
        $check = fn (): int => $this->forged ? throw new Sent(403, 'The link you followed has expired.') : 1;
        Functions\when('check_admin_referer')->alias($check);
        Functions\when('check_ajax_referer')->alias($check);
        Functions\when('map_deep')->alias(static fn (mixed $value, callable $callback): mixed
            => is_array($value) ? array_map(static fn (mixed $item): mixed => is_array($item) ? $item : $callback($item), $value) : $callback($value));
        Functions\when('sanitize_key')->alias(static fn (string $key): string => (string) preg_replace('/[^a-z0-9_\-]/', '', strtolower($key)));
        Functions\when('sanitize_text_field')->alias(static fn (string $text): string => trim(strip_tags($text)));
        Functions\when('wp_unslash')->returnArg();
        Functions\when('wp_admin_notice')->alias(static function (string $message, array $args): void {
            $classes = is_array($args['additional_classes'] ?? null) ? array_filter($args['additional_classes'], is_string(...)) : [];
            $type = is_string($args['type'] ?? null) ? $args['type'] : '';
            echo '<div class="' . implode(' ', ['notice', 'notice-' . $type, ...$classes]) . '"><p>' . $message . '</p></div>';
        });
    }

    private function site(): void
    {
        Functions\when('wp_salt')->alias(fn (): string => $this->salt);
        Functions\when('home_url')->alias(fn (string $path = ''): string => $this->home . $path);
        Functions\when('admin_url')->alias(fn (string $path = ''): string => $this->home . '/wp-admin/' . $path);
        Functions\when('add_query_arg')->alias(static function (array|string $added, string $value, ?string $url = null): string {
            [$query, $address] = is_array($added) ? [$added, $value] : [[$added => $value], (string) $url];

            // As WordPress: the values come encoded.
            return $address . (str_contains($address, '?') ? '&' : '?') . urldecode(http_build_query($query));
        });
        Functions\when('wp_parse_url')->alias(static fn (string $url, int $component = -1): mixed => parse_url($url, $component));
        Functions\when('wp_strip_all_tags')->alias(static fn (string $text): string => strip_tags($text));
        Functions\when('wp_specialchars_decode')->alias(static fn (string $text, int|string $quotes = ENT_NOQUOTES): string
            => htmlspecialchars_decode($text, $quotes === ENT_QUOTES ? ENT_QUOTES : ENT_NOQUOTES));
        Functions\when('wp_timezone_string')->alias(fn (): string => $this->timezone);
        Functions\when('wp_date')->alias(static fn (string $format, int $timestamp): string => gmdate($format, $timestamp));
        Functions\when('get_locale')->alias(fn (): string => $this->siteLocale);
        Functions\when('switch_to_locale')->alias(function (string $locale): bool {
            $changes = $locale !== ($this->switchedTo ?? $this->userLocale);
            $this->switchedTo = $changes ? $locale : $this->switchedTo;

            return $changes;
        });
        Functions\when('restore_previous_locale')->alias(function (): string {
            $this->switchedTo = null;

            return $this->userLocale;
        });
        Functions\when('get_bloginfo')->alias(fn (string $what): string => match ($what) {
            'name' => $this->title,
            'language' => str_replace('_', '-', $this->switchedTo ?? $this->userLocale),
            default => throw new \LogicException('The plugin asks WordPress for ' . $what),
        });
    }

    private function content(): void
    {
        Functions\when('get_post_types')->alias(fn (): array => array_map(
            static fn (string $name, array $type): object => (object) [
                'name' => $name,
                'labels' => (object) ['singular_name' => $type['label']],
                'show_in_nav_menus' => $type['inMenus'] ?? true,
                'exclude_from_search' => !($type['searched'] ?? true),
            ],
            array_keys($this->postTypes),
            $this->postTypes,
        ));
        Functions\when('get_taxonomies')->alias(fn (): array => array_map(
            static fn (string $name, array $taxonomy): object => (object) ['name' => $name, 'labels' => (object) ['singular_name' => $taxonomy['label']]],
            array_keys($this->taxonomies),
            $this->taxonomies,
        ));
        Functions\when('is_post_type_viewable')->justReturn(true);
        Functions\when('is_taxonomy_viewable')->justReturn(true);
        Functions\when('get_posts')->alias(function (array $query): array {
            $type = $query['post_type'];
            self::assertIsString($type);
            self::assertSame('publish', $query['post_status']);
            self::assertFalse($query['has_password']);
            self::assertIsInt($query['numberposts']);

            return array_slice($this->postTypes[$type]['entries'] ?? [], 0, $query['numberposts']);
        });
        Functions\when('get_terms')->alias(function (array $query): array {
            $taxonomy = $query['taxonomy'];
            self::assertIsString($taxonomy);
            self::assertTrue($query['hide_empty']);

            return array_slice($this->taxonomies[$taxonomy]['terms'] ?? [], 0, 1);
        });
        Functions\when('get_post_status')->alias(fn (int $id): string => $this->statuses[$id] ?? 'publish');
        Functions\when('get_permalink')->alias(fn (int $id): string => $this->links[$id] ?? $this->home . '/?p=' . $id);
        Functions\when('get_term_link')->alias(fn (int $term, string $taxonomy): string => $this->home . '/?' . $taxonomy . '=' . $term);
    }

    private function software(): void
    {
        Functions\when('is_multisite')->justReturn(false);
        Functions\when('get_plugins')->alias(fn (): array => $this->pluginsInMemory ??= $this->plugins);
        Functions\when('get_stylesheet')->alias(fn (): string => $this->theme[0]);
        Functions\when('get_template')->alias(fn (): string => $this->theme[1]);
        Functions\when('get_theme_root')->justReturn(ABSPATH . 'wp-content/themes');
        Functions\when('get_file_data')->alias(static function (string $file, array $headers): array {
            $said = [];
            foreach ($headers as $field => $header) {
                self::assertIsString($header);
                $said[$field] = preg_match('/^' . preg_quote($header, '/') . ':(.*)$/m', (string) file_get_contents($file), $found) === 1 ? trim($found[1]) : '';
            }

            return $said;
        });
    }
}
