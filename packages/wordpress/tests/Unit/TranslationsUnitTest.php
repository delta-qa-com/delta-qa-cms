<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

/**
 * Each translation says every text of the plugin, in the files WordPress loads.
 */
final class TranslationsUnitTest extends TestCase
{
    private const LANGUAGES = __DIR__ . '/../../languages/';

    /**
     * @return array<string, string> each message of a PO file, by its source
     */
    private static function messages(string $file): array
    {
        $content = file_get_contents(self::LANGUAGES . $file);
        self::assertIsString($content);
        preg_match_all('/^msgid "(.*)"\nmsgstr "(.*)"$/m', $content, $pairs, PREG_SET_ORDER);
        $messages = [];
        foreach ($pairs as [, $source, $translation]) {
            if ($source !== '') {
                $messages[$source] = $translation;
            }
        }

        return $messages;
    }

    /**
     * @return array<string, array{string}> each translation of the plugin, its PO file by its locale
     */
    public static function locales(): array
    {
        $files = glob(self::LANGUAGES . 'delta-qa-*.po');
        self::assertIsArray($files);
        self::assertNotEmpty($files);
        $locales = [];
        foreach ($files as $file) {
            $locales[substr(basename($file, '.po'), strlen('delta-qa-'))] = [basename($file)];
        }

        return $locales;
    }

    #[Test]
    #[DataProvider('locales')]
    #[TestDox('every text of the template has its translation in $file, and the compiled files exist')]
    public function translation(string $file): void
    {
        $sources = array_keys(self::messages('delta-qa.pot'));
        $translated = self::messages($file);

        self::assertNotEmpty($sources);
        foreach ($sources as $source) {
            self::assertNotSame('', $translated[$source] ?? '', 'no translation for « ' . $source . ' »');
        }
        self::assertSame([], array_diff(array_keys($translated), $sources), 'a translation of a text the plugin no longer says');
        self::assertFileExists(self::LANGUAGES . basename($file, '.po') . '.mo');
        self::assertFileExists(self::LANGUAGES . basename($file, '.po') . '.l10n.php');
    }

    #[Test]
    #[TestDox('no French text says « avis » or « En attente »: in WooCommerce, a customer review and the moderation')]
    public function wordsOfTheShop(): void
    {
        $content = file_get_contents(self::LANGUAGES . 'delta-qa-fr_FR.po');
        self::assertIsString($content);
        preg_match_all('/^msgstr(?:\[\d\])? "(.*)"$/m', $content, $translations);

        self::assertNotEmpty($translations[1]);
        foreach ($translations[1] as $translation) {
            self::assertDoesNotMatchRegularExpression('/\bavis\b|en attente/iu', $translation);
        }
    }
}
