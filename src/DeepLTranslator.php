<?php

declare(strict_types=1);

namespace EugeneErg\DeepLIcuI18nTranslator;

use EugeneErg\DeepLIcuI18nTranslator\Client\DeepLClient;
use EugeneErg\DeepLIcuI18nTranslator\Client\Language;
use EugeneErg\DeepLIcuI18nTranslator\Client\LanguageType;
use EugeneErg\DeepLIcuI18nTranslator\Client\TranslateRequest;
use EugeneErg\HttpProviderIcuI18nTranslator\Batch\Chunks;
use EugeneErg\HttpProviderIcuI18nTranslator\Cache\CachedValue;
use EugeneErg\HttpProviderIcuI18nTranslator\Exceptions\ProviderExceptionInterface;
use EugeneErg\HttpProviderIcuI18nTranslator\Languages\LocaleMatcher;
use EugeneErg\HttpProviderIcuI18nTranslator\Markup\Words;
use EugeneErg\HttpProviderIcuI18nTranslator\Markup\XmlPlaceholders;
use EugeneErg\IcuI18nTranslator\BatchTranslatorInterface;
use EugeneErg\IcuI18nTranslator\Exceptions\UnexpectedTranslateDirectionException;
use EugeneErg\IcuI18nTranslator\ValueObjects\Translated;
use Psr\SimpleCache\CacheInterface;
use Psr\SimpleCache\InvalidArgumentException;

use function array_filter;
use function array_keys;
use function array_map;
use function array_values;
use function strlen;

/**
 * DeepL as a provider of eugene-erg/icu-i18n-translator.
 *
 * Variables travel as XML tags DeepL leaves alone; the context of a message is sent as DeepL's context,
 * which steers the translation and is not billed. Texts without words are not sent. A batch is split
 * into requests of at most 50 texts and about 100 KiB (DeepL takes 128 KiB).
 *
 * The languages are asked once per object, and once per cache TTL when a cache is given.
 */
final readonly class DeepLTranslator implements BatchTranslatorInterface
{
    private XmlPlaceholders $markup;

    private Chunks $chunks;

    /**
     * @var CachedValue<Languages>
     */
    private CachedValue $languages;

    /**
     * @param int<1, max> $cacheTtl seconds the languages are kept in the cache
     */
    public function __construct(
        private DeepLClient $client,
        private Formality $formality = Formality::Default,
        private ModelType|null $modelType = null,
        CacheInterface|null $cache = null,
        int $cacheTtl = 86_400,
    ) {
        $this->markup = new XmlPlaceholders();
        $this->chunks = new Chunks(50, 100_000);
        $this->languages = new CachedValue(Languages::class, 'deepl-icu-i18n-translator.languages', $cache, $cacheTtl);
    }

    /**
     * @throws InvalidArgumentException
     * @throws ProviderExceptionInterface
     * @throws UnexpectedTranslateDirectionException
     */
    public function translate(array $pattern, string $fromLocale, string $toLocale, string|null $context = null): array
    {
        return $this->translateBatch([array_values($pattern)], $fromLocale, $toLocale, $context)[0] ?? [];
    }

    /**
     * @throws InvalidArgumentException
     * @throws ProviderExceptionInterface
     * @throws UnexpectedTranslateDirectionException
     */
    public function translateBatch(array $patterns, string $fromLocale, string $toLocale, string|null $context = null): array
    {
        $languages = $this->languages();
        $source = $languages->source($fromLocale);
        $target = $languages->target($toLocale);

        if ($source === null || $target === null) {
            throw new UnexpectedTranslateDirectionException("DeepL does not translate {$fromLocale} into {$toLocale}.");
        }

        $result = $patterns;
        $encoded = array_map($this->markup->encode(...), array_filter($patterns, Words::in(...)));

        // JSON escapes, quotes and commas
        foreach ($this->chunks->split($encoded, static fn (string $text): int => strlen($text) * 2 + 16) as $chunk) {
            $translations = $this->client->translate($this->request(array_values($chunk), $target, $source, $context));

            foreach (array_keys($chunk) as $position => $index) {
                $result[$index] = $this->markup->decode($translations[$position]->text, $patterns[$index]);
            }
        }

        return array_map(array_values(...), $result);
    }

    /**
     * @throws InvalidArgumentException
     * @throws ProviderExceptionInterface
     * @throws UnexpectedTranslateDirectionException
     */
    public function translateWithDetect(array $pattern, string $toLocale, string|null $context = null): Translated
    {
        $target = $this->languages()->target($toLocale) ?? throw new UnexpectedTranslateDirectionException("DeepL does not translate into {$toLocale}.");
        $translation = $this->client->translate($this->request([$this->markup->encode($pattern)], $target, null, $context))[0];

        return new Translated(
            $translation->detectedSourceLanguage === '' ? '' : LocaleMatcher::locale($translation->detectedSourceLanguage),
            $this->markup->decode($translation->text, $pattern),
        );
    }

    /**
     * @throws InvalidArgumentException
     * @throws ProviderExceptionInterface
     */
    public function canTranslate(string $toLocale, string|null $fromLocale = null): bool
    {
        $languages = $this->languages();

        return $languages->target($toLocale) !== null && ($fromLocale === null || $languages->source($fromLocale) !== null);
    }

    /**
     * @throws InvalidArgumentException
     * @throws ProviderExceptionInterface
     */
    public function languages(): Languages
    {
        return $this->languages->get(fn (): Languages => new Languages($this->client->languages(LanguageType::Source), $this->client->languages(LanguageType::Target)));
    }

    /**
     * @param list<string> $texts XML
     */
    private function request(array $texts, Language $target, string|null $source, string|null $context): TranslateRequest
    {
        return new TranslateRequest(
            texts: $texts,
            targetLanguage: $target->code,
            sourceLanguage: $source,
            context: $context,
            // more and less fail on a language without formality; prefer_ never does
            formality: $target->supportsFormality || $this->formality === Formality::PreferMore || $this->formality === Formality::PreferLess ? $this->formality : null,
            modelType: $this->modelType,
            ignoreTags: [$this->markup->tag],
        );
    }
}
