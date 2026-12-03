<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\DeepLIcuI18nTranslator\Client\DeepLClient;
use EugeneErg\DeepLIcuI18nTranslator\DeepLTranslator;
use EugeneErg\HttpProviderIcuI18nTranslator\Http\HttpJsonClient;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryTranslator;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeHttp;

use function str_replace;

/**
 * DeepL behind the translator of eugene-erg/icu-i18n-translator.
 *
 * @internal
 */
final class WithTheTranslatorTest extends TestCase
{
    private static function languages(): FakeHttp
    {
        return (new FakeHttp())->json([['language' => 'EN']])->json([['language' => 'DE']]);
    }

    private static function deepl(FakeHttp $http): DeepLTranslator
    {
        $factory = new Psr17Factory();

        return new DeepLTranslator(new DeepLClient(new HttpJsonClient($http, $factory, $factory), 'k'));
    }

    #[Test]
    public function anArgumentKeepsItsPlace(): void
    {
        $http = self::languages()->echo(static fn (string $text): string => str_replace('Hello, ', 'Hallo, ', $text));

        $translator = (new InMemoryTranslator(providers: [self::deepl($http)]))->translator;

        $this->assertSame('Hallo, Ann!', $translator->translateMessage('Hello, {name}!', ['name' => 'Ann'], 'de', 'en'));
        $this->assertSame(['text' => ['Hello, <x id="0"/>!']], array_intersect_key($http->body(2), ['text' => true]));
    }

    #[Test]
    public function aLostPlaceholderGoesToTheNextProvider(): void
    {
        $http = self::languages()->echo(static fn (string $text): string => 'Hallo!');

        $translator = (new InMemoryTranslator(dictionary: ['Hello, ' => 'Servus, '], providers: [self::deepl($http)]))->translator;

        $this->assertSame('Servus, Ann!', $translator->translateMessage('Hello, {name}!', ['name' => 'Ann'], 'de', 'en'));
    }
}
