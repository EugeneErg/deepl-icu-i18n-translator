<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\DeepLIcuI18nTranslator\Client\DeepLClient;
use EugeneErg\DeepLIcuI18nTranslator\DeepLTranslator;
use EugeneErg\DeepLIcuI18nTranslator\Formality;
use EugeneErg\DeepLIcuI18nTranslator\Languages;
use EugeneErg\DeepLIcuI18nTranslator\ModelType;
use EugeneErg\HttpProviderIcuI18nTranslator\Http\HttpJsonClient;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\SourceText;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationRequest;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationResult;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\Variable;
use EugeneErg\IcuI18nTranslator\Exceptions\UnexpectedTranslateDirectionException;
use EugeneErg\IcuI18nTranslator\ValueObjects\Translated;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\ArrayCache;
use Tests\Support\FakeHttp;

use function array_fill;
use function count;
use function str_repeat;
use function str_replace;

/**
 * @internal
 */
final class DeepLTranslatorTest extends TestCase
{
    private static function withLanguages(): FakeHttp
    {
        return (new FakeHttp())
            ->json([['language' => 'EN'], ['language' => 'DE']])
            ->json([['language' => 'DE', 'supports_formality' => true], ['language' => 'EN-GB'], ['language' => 'EN-US']]);
    }

    private static function translator(
        FakeHttp $http,
        Formality $formality = Formality::Default,
        ModelType|null $modelType = null,
        ArrayCache|null $cache = null,
        string|null $glossary = null,
    ): DeepLTranslator {
        $factory = new Psr17Factory();

        return new DeepLTranslator(new DeepLClient(new HttpJsonClient($http, $factory, $factory), 'k'), $formality, $modelType, $cache, 3600, $glossary);
    }

    /**
     * @param list<list<string|Variable>> $patterns
     */
    private static function request(array $patterns, string|null $fromLocale, string $toLocale, string|null $context = null): TranslationRequest
    {
        return new TranslationRequest(array_map(static fn (array $pattern): SourceText => new SourceText($pattern, $context), $patterns), $toLocale, $fromLocale);
    }

    /**
     * @return array<int, list<string|Variable>>
     */
    private static function patterns(TranslationResult $result): array
    {
        return array_map(static fn (Translated $translated): array => $translated->pattern, $result->translated);
    }

    #[Test]
    public function variablesSurviveTheTrip(): void
    {
        $http = self::withLanguages()->echo(static fn (string $text): string => str_replace(['Hello', 'friends'], ['Hallo', 'Freunde'], $text));

        $translated = self::translator($http)->translate(self::request([['Hello ', new Variable(0), ' & friends']], 'en', 'de_DE', 'a greeting'));

        $this->assertEquals([['Hallo ', new Variable(0), ' & Freunde']], self::patterns($translated));
        $this->assertSame([
            'text' => ['Hello <x id="0"/> &amp; friends'],
            'target_lang' => 'DE',
            'tag_handling' => 'xml',
            'preserve_formatting' => true,
            'source_lang' => 'EN',
            'context' => 'a greeting',
            'ignore_tags' => ['x'],
        ], $http->body(2));
    }

    #[Test]
    public function textsWithoutWordsAreNotSent(): void
    {
        $http = self::withLanguages()->echo(static fn (string $text): string => 'T:' . $text);

        $translated = self::translator($http)->translate(self::request([[new Variable(0), ' – 5'], ['Hi'], ['42']], 'en', 'de'));

        $this->assertEquals([[new Variable(0), ' – 5'], ['T:Hi'], ['42']], self::patterns($translated));
        $this->assertSame(['Hi'], $http->body(2)['text']);
    }

    #[Test]
    public function aBatchOfOnlyNumbersAsksNothing(): void
    {
        $http = self::withLanguages();

        $this->assertSame([['1'], []], self::patterns(self::translator($http)->translate(self::request([['1'], []], 'en', 'de'))));
        $this->assertCount(2, $http->requests);
    }

    #[Test]
    public function aBigBatchIsSplitIntoRequests(): void
    {
        $http = self::withLanguages();
        $echo = static fn (string $text): string => $text;
        $http->echo($echo)->echo($echo)->echo($echo);

        $patterns = [...array_fill(0, 51, ['word']), [str_repeat('a', 60_000)]];
        $translated = self::translator($http)->translate(self::request($patterns, 'en', 'de'));

        $this->assertCount(52, $translated->translated);
        $this->assertSame([50, 1, 1], [count((array) $http->body(2)['text']), count((array) $http->body(3)['text']), count((array) $http->body(4)['text'])]);
    }

    #[Test]
    public function formalityGoesOnlyWhereTheLanguageHasIt(): void
    {
        $echo = static fn (string $text): string => $text;
        $http = self::withLanguages()->echo($echo)->echo($echo);
        $translator = self::translator($http, Formality::More, ModelType::LatencyOptimized);

        $translator->translate(self::request([['Hi']], 'en', 'de'));
        $translator->translate(self::request([['Hi']], 'de', 'en_GB'));

        $this->assertSame('more', $http->body(2)['formality']);
        $this->assertSame('latency_optimized', $http->body(2)['model_type']);
        $this->assertArrayNotHasKey('formality', $http->body(3));
    }

    #[Test]
    public function theGlossaryGoesWithEveryRequest(): void
    {
        $http = self::withLanguages()->echo(static fn (string $text): string => $text);

        self::translator($http, glossary: 'g-1')->translate(self::request([['Hi']], 'en', 'de'));

        $this->assertSame('g-1', $http->body(2)['glossary_id']);
    }

    #[Test]
    public function aPreferredFormalityGoesEverywhere(): void
    {
        $http = self::withLanguages()->echo(static fn (string $text): string => $text);

        self::translator($http, Formality::PreferLess)->translate(self::request([['Hi']], 'de', 'en_GB'));

        $this->assertSame('prefer_less', $http->body(2)['formality']);
    }

    #[Test]
    public function theSourceLanguageCanBeDetected(): void
    {
        $http = self::withLanguages()->echo(static fn (string $text): string => 'Hallo', 'EN')->echo(static fn (string $text): string => 'Hallo', '');
        $translator = self::translator($http);

        $first = $translator->translate(self::request([['Hello']], null, 'de'))->translated[0];
        $second = $translator->translate(self::request([['Hello']], null, 'de'))->translated[0];

        $this->assertSame(['en', ['Hallo']], [$first->locale, $first->pattern]);
        $this->assertNull($second->locale);
        $this->assertArrayNotHasKey('source_lang', $http->body(2));
    }

    #[Test]
    public function theDirectionsComeFromTheLanguagesOfDeepL(): void
    {
        $translator = self::translator(self::withLanguages());

        $this->assertTrue($translator->canTranslate('de', 'en'));
        $this->assertTrue($translator->canTranslate('en_GB'));
        $this->assertFalse($translator->canTranslate('tlh'));
        $this->assertFalse($translator->canTranslate('de', 'tlh'));
    }

    #[Test]
    public function anUnknownDirectionIsRefused(): void
    {
        $this->expectException(UnexpectedTranslateDirectionException::class);

        self::translator(self::withLanguages())->translate(self::request([['Hi']], 'tlh', 'de'));
    }

    #[Test]
    public function anUnknownTargetIsRefusedWhenDetecting(): void
    {
        $this->expectException(UnexpectedTranslateDirectionException::class);

        self::translator(self::withLanguages())->translate(self::request([['Hi']], null, 'tlh'));
    }

    #[Test]
    public function theLanguagesAreAskedOnceAndCached(): void
    {
        $cache = new ArrayCache();
        $http = self::withLanguages();

        self::translator($http, cache: $cache)->canTranslate('de');
        self::translator($http, cache: $cache)->canTranslate('de');
        $translator = self::translator($http, cache: $cache);

        $this->assertSame($translator->languages(), $translator->languages());
        $this->assertCount(2, $http->requests);
        $this->assertInstanceOf(Languages::class, $cache->values['deepl-icu-i18n-translator.languages']);
        $this->assertSame(3600, $cache->ttls['deepl-icu-i18n-translator.languages']);
    }
}
