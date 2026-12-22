<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress\Tests\Unit;

use Brain\Monkey\Functions;
use DeltaQa\WordPress\Tests\Support\PluginTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * The plugin as WordPress loads it: the address of Delta-QA written in `wp-config.php`, and an update of the plugin
 * itself.
 */
final class PluginUnitTest extends PluginTestCase
{
    /** `define( 'DELTA_QA_APP_URL', … );` in `wp-config.php`: read by the next request. */
    private function configured(mixed $address): void
    {
        define('DELTA_QA_APP_URL', $address);
        $this->request();
    }

    #[Test]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    #[TestDox('the address of Delta-QA mistyped in wp-config.php stops the plugin, never the site: an administrator reads what to correct')]
    public function mistypedAddress(): void
    {
        $this->configured('delta-qa.gooddeal.example');

        $notice = $this->printed('admin_notices');
        self::assertStringContainsString('<div class="notice notice-error"><p>Delta-QA does not check this site: the address of Delta-QA written in wp-config.php (DELTA_QA_APP_URL) is not a web address. Correct it, for example: https://delta-qa.example.com</p></div>', $notice);
        $this->canManage = false;
        self::assertSame('', $this->printed('admin_notices'));

        $this->inTheAdmin = false;
        $this->request();
        $this->updated(['action' => 'update', 'type' => 'plugin']);
        self::assertSame([], $this->events);
    }

    #[Test]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    #[TestDox('the plugin deleted while that address is mistyped: the log says the access was not withdrawn, nothing is left')]
    public function deletedWithAMistypedAddress(): void
    {
        $this->connected();
        $this->configured(['https://delta-qa.gooddeal.example']);

        $this->deletesThePlugin();

        self::assertSame([], $this->deltaQa->calls);
        self::assertCount(1, $this->logged());
        self::assertStringContainsString('the access of the site was not withdrawn', $this->logged()[0]);
        self::assertSame([], array_filter(array_keys($this->options), static fn (string $name): bool => str_starts_with($name, 'delta_qa_')));
    }

    #[Test]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    #[TestDox('deleted so from a site that was never connected, it says nothing: there is no access to withdraw')]
    public function deletedWithAMistypedAddressNeverConnected(): void
    {
        $this->configured('delta-qa.gooddeal.example');

        $this->deletesThePlugin();

        self::assertSame([], $this->logged());
    }

    #[Test]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    #[TestDox('a Delta-QA installed on premise: the window opens there, and its links carry no campaign')]
    public function onPremise(): void
    {
        $this->configured('https://delta-qa.gooddeal.example/');
        $calls = [];
        Functions\when('wp_remote_request')->alias(static function (string $url) use (&$calls): \WP_Error {
            $calls[] = $url;

            return new \WP_Error('http_request_failed', 'out of reach');
        });

        $this->ends('admin_post_delta_qa_connect');

        self::assertSame(['https://delta-qa.gooddeal.example/.well-known/oauth-authorization-server'], $calls);
        $site = ['id' => 'site-1', 'url' => 'https://gooddeal.example/', 'client' => 'client-1', 'deltaQa' => 'https://delta-qa.gooddeal.example/api/cms/v1', 'linkedAt' => hash('sha256', 'gooddeal.example:')];
        $this->options['delta_qa_site'] = $site;
        $this->request();
        self::assertStringContainsString('<a href="https://delta-qa.gooddeal.example/sites" target="_blank" rel="noopener">See in Delta-QA</a>', $this->page());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function regionalLanguages(): iterable
    {
        yield 'French of Canada' => ['fr_CA', 'fr_FR'];
        yield 'formal German' => ['de_DE_formal', 'de_DE'];
        yield 'Spanish of Mexico' => ['es_MX', 'es_ES'];
        yield 'Portuguese of Portugal' => ['pt_PT', 'pt_BR'];
        yield 'Arabic of Morocco' => ['ary', 'ar'];
        yield 'French of France' => ['fr_FR', 'fr_FR'];
        yield 'traditional Chinese, another writing' => ['zh_TW', 'zh_TW'];
        yield 'Italian, that the plugin does not speak' => ['it_IT', 'it_IT'];
    }

    #[Test]
    #[DataProvider('regionalLanguages')]
    #[TestDox('an admin in $locale reads the plugin in $spoken')]
    public function regionalLanguage(string $locale, string $spoken): void
    {
        $languages = dirname(__DIR__, 2) . '/languages/';

        self::assertSame($languages . 'delta-qa-' . $spoken . '.mo', $this->translationFile($languages . 'delta-qa-' . $locale . '.mo', 'delta-qa'));
    }

    #[Test]
    #[TestDox('a region with a translation of its own reads that one')]
    public function translatedForTheRegion(): void
    {
        $languages = ABSPATH . 'wp-content/languages/plugins/';
        mkdir($languages, 0777, true);
        touch($languages . 'delta-qa-fr_CA.mo');
        touch($languages . 'delta-qa-fr_FR.mo');

        self::assertSame($languages . 'delta-qa-fr_CA.mo', $this->translationFile($languages . 'delta-qa-fr_CA.mo', 'delta-qa'));
        self::assertSame($languages . 'delta-qa-fr_FR.mo', $this->translationFile($languages . 'delta-qa-fr_BE.mo', 'delta-qa'));
    }

    #[Test]
    #[TestDox('the translation of another plugin is left as it is')]
    public function languageOfAnotherPlugin(): void
    {
        $file = dirname(__DIR__, 2) . '/languages/delta-qa-fr_CA.mo';

        self::assertSame($file, $this->translationFile($file, 'woocommerce'));
    }

    /** The file WordPress loads for a text domain, once the plugin has had its say. */
    private function translationFile(string $file, string $domain): mixed
    {
        self::assertCount(1, $this->hooks['load_textdomain_mofile'] ?? []);

        return ($this->hooks['load_textdomain_mofile'][0]['callback'])($file, $domain);
    }

    #[Test]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    #[TestDox('WordPress updates the plugin itself: what runs then is loaded already, its files being those of another version')]
    public function updatesItself(): void
    {
        $before = get_declared_classes();
        $this->happens('pre_auto_update', 'plugin', (object) ['plugin' => 'delta-qa/delta-qa.php', 'new_version' => '9.9.9'], ABSPATH);
        $this->updated(['action' => 'update', 'type' => 'plugin', 'plugins' => ['delta-qa/delta-qa.php']]);
        $this->happens('automatic_updates_complete', ['plugin' => [(object) ['item' => (object) ['plugin' => 'delta-qa/delta-qa.php', 'new_version' => '9.9.9'], 'result' => true]]]);
        foreach (['delta_qa_report_updates', 'delta_qa_hourly', 'delta_qa_read_site'] as $task) {
            $this->happens($task);
        }

        self::assertSame([], array_values(array_diff(get_declared_classes(), $before)));
        self::assertNotNull($this->plannedIn('delta_qa_report_updates'));
    }
}
