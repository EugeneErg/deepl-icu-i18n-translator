<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\DeepLIcuI18nTranslator\Client\DeepLClient;
use EugeneErg\DeepLIcuI18nTranslator\Client\LanguageType;
use EugeneErg\DeepLIcuI18nTranslator\Client\TranslateRequest;
use EugeneErg\DeepLIcuI18nTranslator\Formality;
use EugeneErg\DeepLIcuI18nTranslator\ModelType;
use EugeneErg\HttpProviderIcuI18nTranslator\Exceptions\InvalidResponseException;
use EugeneErg\HttpProviderIcuI18nTranslator\Http\HttpJsonClient;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeHttp;

/**
 * @internal
 */
final class DeepLClientTest extends TestCase
{
    private static function client(FakeHttp $http, string $key = 'k', string|null $baseUrl = null): DeepLClient
    {
        $factory = new Psr17Factory();

        return new DeepLClient(new HttpJsonClient($http, $factory, $factory), $key, $baseUrl);
    }

    #[Test]
    public function aFreeKeyGoesToTheFreeApi(): void
    {
        $http = (new FakeHttp())->json([])->json([])->json([]);

        self::client($http, 'k:fx')->languages(LanguageType::Source);
        self::client($http, 'k')->languages(LanguageType::Target);
        self::client($http, 'k', 'http://proxy.test/')->languages(LanguageType::Target);

        $this->assertSame('https://api-free.deepl.com/v2/languages?type=source', (string) $http->requests[0]->getUri());
        $this->assertSame('https://api.deepl.com/v2/languages?type=target', (string) $http->requests[1]->getUri());
        $this->assertSame('http://proxy.test/v2/languages?type=target', (string) $http->requests[2]->getUri());
        $this->assertSame('DeepL-Auth-Key k:fx', $http->requests[0]->getHeaderLine('Authorization'));
    }

    #[Test]
    public function languagesAreRead(): void
    {
        $http = (new FakeHttp())->json([
            ['language' => 'DE', 'name' => 'German', 'supports_formality' => true],
            ['language' => 'EN-GB'],
        ]);

        $languages = self::client($http)->languages(LanguageType::Target);

        $this->assertSame(['DE', 'EN-GB'], [$languages[0]->code, $languages[1]->code]);
        $this->assertSame(['German', ''], [$languages[0]->name, $languages[1]->name]);
        $this->assertSame([true, false], [$languages[0]->supportsFormality, $languages[1]->supportsFormality]);
    }

    #[Test]
    public function aLanguageWithoutACodeIsRefused(): void
    {
        $this->expectExceptionObject(new InvalidResponseException('DeepL answered a language without a code.'));

        self::client((new FakeHttp())->json([['name' => 'German']]))->languages(LanguageType::Source);
    }

    #[Test]
    public function theRequestCarriesOnlyWhatIsSet(): void
    {
        $http = (new FakeHttp())->json(['translations' => [['text' => 'a', 'detected_source_language' => 'EN']]])
            ->json(['translations' => [['text' => 'b']]]);

        $all = self::client($http)->translate(new TranslateRequest(['x'], 'DE', 'EN', 'ctx', Formality::Less, ModelType::QualityOptimized, ['x'], 'g-1'));
        $bare = self::client($http)->translate(new TranslateRequest(['y'], 'DE', context: '', formality: Formality::Default));

        $this->assertSame([
            'text' => ['x'],
            'target_lang' => 'DE',
            'tag_handling' => 'xml',
            'preserve_formatting' => true,
            'source_lang' => 'EN',
            'context' => 'ctx',
            'formality' => 'less',
            'model_type' => 'quality_optimized',
            'ignore_tags' => ['x'],
            'glossary_id' => 'g-1',
            'customizations' => ['on_no_match' => 'skip'],
        ], $http->body(0));
        $this->assertSame(['text' => ['y'], 'target_lang' => 'DE', 'tag_handling' => 'xml', 'preserve_formatting' => true], $http->body(1));
        $this->assertSame(['a', 'EN'], [$all[0]->text, $all[0]->detectedSourceLanguage]);
        $this->assertSame(['b', ''], [$bare[0]->text, $bare[0]->detectedSourceLanguage]);
    }

    #[Test]
    public function asManyTranslationsAsTextsAreAnswered(): void
    {
        $this->expectExceptionObject(new InvalidResponseException('DeepL answered 1 translations for 2 texts.'));

        self::client((new FakeHttp())->json(['translations' => [['text' => 'a']]]))->translate(new TranslateRequest(['x', 'y'], 'DE'));
    }

    #[Test]
    public function anAnswerWithoutTranslationsIsRefused(): void
    {
        $this->expectExceptionObject(new InvalidResponseException('DeepL answered no translations for 1 texts.'));

        self::client((new FakeHttp())->json(['message' => 'odd']))->translate(new TranslateRequest(['x'], 'DE'));
    }

    #[Test]
    public function aTranslationWithoutTextIsRefused(): void
    {
        $this->expectExceptionObject(new InvalidResponseException('DeepL answered a translation without a text.'));

        self::client((new FakeHttp())->json(['translations' => ['odd']]))->translate(new TranslateRequest(['x'], 'DE'));
    }
}
