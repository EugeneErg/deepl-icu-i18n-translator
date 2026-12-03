<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\DeepLIcuI18nTranslator\Client\Language;
use EugeneErg\DeepLIcuI18nTranslator\Languages;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
final class LanguagesTest extends TestCase
{
    private static function languages(): Languages
    {
        return new Languages(
            [new Language('EN', 'English'), new Language('DE', 'German'), new Language('ZH', 'Chinese')],
            [
                new Language('DE', 'German', true),
                new Language('EN-GB', 'English (British)'),
                new Language('EN-US', 'English (American)'),
                new Language('PT-BR', 'Portuguese (Brazilian)', true),
                new Language('PT-PT', 'Portuguese (European)', true),
                new Language('ZH', 'Chinese'),
                new Language('ZH-HANS', 'Chinese (simplified)'),
                new Language('ZH-HANT', 'Chinese (traditional)'),
            ],
        );
    }

    #[Test]
    #[DataProvider('provideATargetIsTheClosestVariantCases')]
    public function aTargetIsTheClosestVariant(string $locale, string|null $code): void
    {
        $this->assertSame($code, self::languages()->target($locale)?->code);
    }

    /**
     * @return iterable<string, array{string, string|null}>
     */
    public static function provideATargetIsTheClosestVariantCases(): iterable
    {
        yield 'plain' => ['de_DE', 'DE'];

        yield 'British' => ['en_GB', 'EN-GB'];

        yield 'English without a region' => ['en', 'EN-US'];

        yield 'English of a region DeepL lacks' => ['en_AU', 'EN-US'];

        yield 'Brazilian' => ['pt-BR', 'PT-BR'];

        yield 'Portuguese' => ['pt', 'PT-PT'];

        yield 'traditional by script' => ['zh_Hant', 'ZH-HANT'];

        yield 'traditional by region' => ['zh_TW', 'ZH-HANT'];

        yield 'simplified' => ['zh_CN', 'ZH'];

        yield 'Chinese' => ['zh', 'ZH'];

        yield 'unknown' => ['tlh', null];
    }

    #[Test]
    public function aSourceIsALanguage(): void
    {
        $this->assertSame('EN', self::languages()->source('en_GB'));
        $this->assertSame('ZH', self::languages()->source('zh_Hant_TW'));
        $this->assertNull(self::languages()->source('tlh'));
    }

    #[Test]
    public function codesBecomeLocales(): void
    {
        $this->assertSame('en', Languages::locale('EN'));
        $this->assertSame('pt_BR', Languages::locale('PT-BR'));
        $this->assertSame('zh_Hant', Languages::locale('ZH-HANT'));
    }

    #[Test]
    public function theListsAreKept(): void
    {
        $this->assertCount(3, self::languages()->sources());
        $this->assertCount(8, self::languages()->targets());
    }
}
