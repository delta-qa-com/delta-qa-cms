<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\WordPress\Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

/**
 * The French translation says every text of the plugin, in the files WordPress loads.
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

    #[Test]
    #[TestDox('every text of the template has its French translation, and the compiled files exist')]
    public function french(): void
    {
        $sources = array_keys(self::messages('delta-qa.pot'));
        $french = self::messages('delta-qa-fr_FR.po');

        self::assertNotEmpty($sources);
        foreach ($sources as $source) {
            self::assertNotSame('', $french[$source] ?? '', 'no French for « ' . $source . ' »');
        }
        self::assertSame([], array_diff(array_keys($french), $sources), 'a translation of a text the plugin no longer says');
        self::assertFileExists(self::LANGUAGES . 'delta-qa-fr_FR.mo');
        self::assertFileExists(self::LANGUAGES . 'delta-qa-fr_FR.l10n.php');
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
