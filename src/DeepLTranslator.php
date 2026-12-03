<?php

declare(strict_types=1);

namespace EugeneErg\DeepLIcuI18nTranslator;

use EugeneErg\DeepLIcuI18nTranslator\Client\DeepLClient;
use EugeneErg\DeepLIcuI18nTranslator\Client\Language;
use EugeneErg\DeepLIcuI18nTranslator\Client\LanguageType;
use EugeneErg\DeepLIcuI18nTranslator\Client\TranslateRequest;
use EugeneErg\DeepLIcuI18nTranslator\Exceptions\InvalidResponseException;
use EugeneErg\DeepLIcuI18nTranslator\Exceptions\TransportException;
use EugeneErg\IcuI18nTranslator\BatchTranslatorInterface;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\Variable;
use EugeneErg\IcuI18nTranslator\Exceptions\UnexpectedTranslateDirectionException;
use EugeneErg\IcuI18nTranslator\ValueObjects\Translated;
use Psr\SimpleCache\CacheInterface;
use Psr\SimpleCache\InvalidArgumentException;

use function array_keys;
use function array_values;
use function count;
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
final class DeepLTranslator implements BatchTranslatorInterface
{
    private const MAX_TEXTS = 50;

    private const MAX_BYTES = 100_000;

    private const CACHE_KEY = 'deepl-icu-i18n-translator.languages';

    private Languages|null $languages = null;

    /**
     * @param int<1, max> $cacheTtl seconds the languages are kept in the cache
     */
    public function __construct(
        private readonly DeepLClient $client,
        private readonly Formality $formality = Formality::Default,
        private readonly ModelType|null $modelType = null,
        private readonly CacheInterface|null $cache = null,
        private readonly int $cacheTtl = 86_400,
    ) {
    }

    /**
     * @throws InvalidArgumentException
     * @throws InvalidResponseException
     * @throws TransportException
     * @throws UnexpectedTranslateDirectionException
     */
    public function translate(array $pattern, string $fromLocale, string $toLocale, string|null $context = null): array
    {
        return $this->translateBatch([array_values($pattern)], $fromLocale, $toLocale, $context)[0] ?? [];
    }

    /**
     * @throws InvalidArgumentException
     * @throws InvalidResponseException
     * @throws TransportException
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
        $words = [];

        foreach ($patterns as $index => $pattern) {
            if (XmlPattern::hasWords($pattern)) {
                $words[$index] = $pattern;
            }
        }

        foreach ($this->chunks($words) as $chunk) {
            $translations = $this->client->translate($this->request($chunk, $target, $source, $context));

            foreach (array_keys($chunk) as $position => $index) {
                $result[$index] = XmlPattern::decode($translations[$position]->text, $patterns[$index]);
            }
        }

        return array_map(array_values(...), $result);
    }

    /**
     * @throws InvalidArgumentException
     * @throws InvalidResponseException
     * @throws TransportException
     * @throws UnexpectedTranslateDirectionException
     */
    public function translateWithDetect(array $pattern, string $toLocale, string|null $context = null): Translated
    {
        $target = $this->languages()->target($toLocale) ?? throw new UnexpectedTranslateDirectionException("DeepL does not translate into {$toLocale}.");
        $translation = $this->client->translate($this->request([$pattern], $target, null, $context))[0];

        return new Translated(
            $translation->detectedSourceLanguage === '' ? '' : Languages::locale($translation->detectedSourceLanguage),
            XmlPattern::decode($translation->text, $pattern),
        );
    }

    /**
     * @throws InvalidArgumentException
     * @throws InvalidResponseException
     * @throws TransportException
     */
    public function canTranslate(string $toLocale, string|null $fromLocale = null): bool
    {
        $languages = $this->languages();

        return $languages->target($toLocale) !== null && ($fromLocale === null || $languages->source($fromLocale) !== null);
    }

    /**
     * @throws InvalidArgumentException
     * @throws InvalidResponseException
     * @throws TransportException
     */
    public function languages(): Languages
    {
        if ($this->languages !== null) {
            return $this->languages;
        }

        $cached = $this->cache?->get(self::CACHE_KEY);

        if (!$cached instanceof Languages) {
            $cached = new Languages($this->client->languages(LanguageType::Source), $this->client->languages(LanguageType::Target));
            $this->cache?->set(self::CACHE_KEY, $cached, $this->cacheTtl);
        }

        return $this->languages = $cached;
    }

    /**
     * @param array<int, array<string|Variable>> $patterns
     */
    private function request(array $patterns, Language $target, string|null $source, string|null $context): TranslateRequest
    {
        return new TranslateRequest(
            texts: array_values(array_map(XmlPattern::encode(...), $patterns)),
            targetLanguage: $target->code,
            sourceLanguage: $source,
            context: $context,
            // more and less fail on a language without formality; prefer_ never does
            formality: $target->supportsFormality || $this->formality === Formality::PreferMore || $this->formality === Formality::PreferLess ? $this->formality : null,
            modelType: $this->modelType,
            ignoreTags: [XmlPattern::TAG],
        );
    }

    /**
     * @param array<int, array<string|Variable>> $patterns
     *
     * @return list<array<int, array<string|Variable>>>
     */
    private function chunks(array $patterns): array
    {
        $chunks = [];
        $chunk = [];
        $bytes = 0;

        foreach ($patterns as $index => $pattern) {
            $size = strlen(XmlPattern::encode($pattern)) * 2 + 16; // JSON escapes, quotes and commas

            if ($chunk !== [] && (count($chunk) === self::MAX_TEXTS || $bytes + $size > self::MAX_BYTES)) {
                $chunks[] = $chunk;
                $chunk = [];
                $bytes = 0;
            }

            $chunk[$index] = $pattern;
            $bytes += $size;
        }

        if ($chunk !== []) {
            $chunks[] = $chunk;
        }

        return $chunks;
    }
}
