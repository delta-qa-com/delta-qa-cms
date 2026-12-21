<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress\Tests\Support;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

/**
 * WordPress simulated by Brain Monkey: options and transients in memory, the site at
 * `https://shop.example`, its admin at `/wp-admin/`, translations and escaping as they are.
 */
abstract class WordPressTestCase extends TestCase
{
    /** @var array<string, mixed> */
    protected array $options = [];

    /** @var array<string, mixed> */
    protected array $transients = [];

    /** @var array<string, bool> */
    protected array $autoloaded = [];

    protected string $home = 'https://shop.example';

    protected string $salt = 'the-secret-keys-of-wp-config';

    protected string $timezone = 'Europe/Paris';

    /**
     * The public types of content, by name: their entries, latest first, by identifier.
     *
     * @var array<string, array{label: string, entries: list<int>}>
     */
    protected array $postTypes = [];

    /**
     * The public taxonomies, by name: their terms, the most used first.
     *
     * @var array<string, array{label: string, terms: list<int>}>
     */
    protected array $taxonomies = [];

    /** @var array<int, string> the status of each entry, `publish` when absent */
    protected array $statuses = [];

    /**
     * WP-Cron: the single events planned, in order.
     *
     * @var list<array{timestamp: int, hook: string, args: array<array-key, mixed>}>
     */
    protected array $events = [];

    /**
     * The lines written in the error log.
     *
     * @var list<string>
     */
    protected array $logged = [];

    protected function setUp(): void
    {
        parent::setUp();
        Monkey\setUp();
        Functions\stubTranslationFunctions();
        Functions\stubEscapeFunctions();
        Functions\when('wp_salt')->alias(fn (): string => $this->salt);
        Functions\when('get_option')->alias(fn (string $name, mixed $default = false): mixed
            => array_key_exists($name, $this->options) ? $this->options[$name] : $default);
        Functions\when('update_option')->alias(function (string $name, mixed $value, ?bool $autoload = null): bool {
            // As the next request reads it from the database: a boolean comes back as '1' or ''.
            $this->options[$name] = is_bool($value) ? ($value ? '1' : '') : $value;
            $this->autoloaded[$name] = $autoload ?? true;

            return true;
        });
        Functions\when('delete_option')->alias(function (string $name): bool {
            unset($this->options[$name]);

            return true;
        });
        Functions\when('set_transient')->alias(function (string $name, mixed $value): bool {
            $this->transients[$name] = $value;

            return true;
        });
        Functions\when('get_transient')->alias(fn (string $name): mixed => $this->transients[$name] ?? false);
        Functions\when('delete_transient')->alias(function (string $name): bool {
            unset($this->transients[$name]);

            return true;
        });
        Functions\when('wp_schedule_single_event')->alias(function (int $timestamp, string $hook, array $args = [], bool $wpError = false): bool|\WP_Error {
            foreach ($this->events as $event) {
                if ($event['hook'] === $hook && $event['args'] === $args && abs($event['timestamp'] - $timestamp) < 600) {
                    return $wpError ? new \WP_Error('duplicate_event', 'A duplicate event already exists.') : false;
                }
            }
            $this->events[] = ['timestamp' => $timestamp, 'hook' => $hook, 'args' => $args];

            return true;
        });
        Functions\when('wp_clear_scheduled_hook')->alias(function (string $hook): int {
            $before = count($this->events);
            $this->events = array_values(array_filter($this->events, static fn (array $event): bool => $event['hook'] !== $hook));

            return $before - count($this->events);
        });
        Functions\when('wp_nonce_field')->alias(static function (string $action, string $name = '_wpnonce'): string {
            $field = '<input type="hidden" name="' . $name . '" value="nonce-of-' . $action . '">';
            echo $field;

            return $field;
        });
        Functions\when('map_deep')->alias(static fn (mixed $value, callable $callback): mixed
            => is_array($value) ? array_map(static fn (mixed $item): mixed => is_array($item) ? $item : $callback($item), $value) : $callback($value));
        Functions\when('home_url')->alias(fn (string $path = ''): string => $this->home . $path);
        Functions\when('admin_url')->alias(fn (string $path = ''): string => $this->home . '/wp-admin/' . $path);
        Functions\when('wp_parse_url')->alias(fn (string $url, int $component = -1): mixed => parse_url($url, $component));
        Functions\when('wp_strip_all_tags')->alias(fn (string $text): string => strip_tags($text));
        Functions\when('wp_specialchars_decode')->alias(static fn (string $text, int|string $quotes = ENT_NOQUOTES): string
            => htmlspecialchars_decode($text, $quotes === ENT_QUOTES ? ENT_QUOTES : ENT_NOQUOTES));
        // The title as WordPress keeps it: escaped for HTML when it is saved.
        Functions\when('get_bloginfo')->alias(fn (string $what): string => match ($what) {
            'name' => 'Bougies d&#039;ici &amp; d&#039;ailleurs',
            'version' => '6.9',
            'language' => 'fr-FR',
            default => '',
        });
        Functions\when('wp_timezone_string')->alias(fn (): string => $this->timezone);
        Functions\when('get_post_types')->alias(fn (): array => array_map(
            static fn (string $name, array $type): object => (object) ['name' => $name, 'labels' => (object) ['singular_name' => $type['label']]],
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
        Functions\when('get_permalink')->alias(fn (int $id): string => $this->home . '/?p=' . $id);
        Functions\when('get_term_link')->alias(fn (int $term, string $taxonomy): string => $this->home . '/?' . $taxonomy . '=' . $term);
    }

    /**
     * @return \Closure(string): void what the plugin writes in the error log, kept by the test
     */
    protected function errorLog(): \Closure
    {
        return function (string $sentence): void {
            $this->logged[] = $sentence;
        };
    }

    /**
     * Runs the events of WP-Cron due now, as WordPress does, the ones planned meanwhile waiting the next run.
     *
     * @param callable(array<array-key, mixed>, int): void $send the callback of the event
     */
    protected function runCron(callable $send, int $now): void
    {
        $due = array_values(array_filter($this->events, static fn (array $event): bool => $event['timestamp'] <= $now));
        $this->events = array_values(array_filter($this->events, static fn (array $event): bool => $event['timestamp'] > $now));
        foreach ($due as $event) {
            $update = $event['args'][0];
            $attempt = $event['args'][1];
            self::assertIsArray($update);
            self::assertIsInt($attempt);
            $send($update, $attempt);
        }
    }

    protected function tearDown(): void
    {
        Monkey\tearDown();
        parent::tearDown();
    }
}
