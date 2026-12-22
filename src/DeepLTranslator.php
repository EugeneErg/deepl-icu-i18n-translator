<?php

declare(strict_types=1);

namespace EugeneErg\DeepLIcuI18nTranslator;

use EugeneErg\DeepLIcuI18nTranslator\Client\DeepLClient;
use EugeneErg\DeepLIcuI18nTranslator\Client\Language;
use EugeneErg\DeepLIcuI18nTranslator\Client\LanguageType;
use EugeneErg\DeepLIcuI18nTranslator\Client\TranslatedText;
use EugeneErg\DeepLIcuI18nTranslator\Client\TranslateRequest;
use EugeneErg\HttpProviderIcuI18nTranslator\Batch\Answer;
use EugeneErg\HttpProviderIcuI18nTranslator\Batch\Chunks;
use EugeneErg\HttpProviderIcuI18nTranslator\Batch\Requests;
use EugeneErg\HttpProviderIcuI18nTranslator\Cache\CachedValue;
use EugeneErg\HttpProviderIcuI18nTranslator\Exceptions\ProviderExceptionInterface;
use EugeneErg\HttpProviderIcuI18nTranslator\Languages\LocaleMatcher;
use EugeneErg\HttpProviderIcuI18nTranslator\Markup\XmlPlaceholders;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationRequest;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationResult;
use EugeneErg\IcuI18nTranslator\Exceptions\UnexpectedTranslateDirectionException;
use EugeneErg\IcuI18nTranslator\TranslatorInterface;
use Psr\SimpleCache\CacheInterface;
use Psr\SimpleCache\InvalidArgumentException;

use function strlen;

/**
 * DeepL as a provider of eugene-erg/icu-i18n-translator.
 *
 * Variables travel as XML tags DeepL leaves alone; the context of a message is sent as DeepL's context,
 * which steers the translation and is not billed; texts of different contexts go in requests of their own. Texts without words are not sent. A request is split
 * into requests of at most 50 texts and about 100 KiB (DeepL takes 128 KiB).
 *
 * The languages are asked once per object, and once per cache TTL when a cache is given.
 */
final readonly class DeepLTranslator implements TranslatorInterface
{
    private XmlPlaceholders $markup;

    private Requests $requests;

    /**
     * @var CachedValue<Languages>
     */
    private CachedValue $languages;

    /**
     * @param int<1, max> $cacheTtl seconds the languages are kept in the cache
     * @param string|null $glossary the id of a glossary of your DeepL account, for every direction it has
     */
    public function __construct(
        private DeepLClient $client,
        private Formality $formality = Formality::Default,
        private ModelType|null $modelType = null,
        CacheInterface|null $cache = null,
        int $cacheTtl = 86_400,
        private string|null $glossary = null,
    ) {
        $this->markup = new XmlPlaceholders();
        // JSON escapes, quotes and commas count too
        $this->requests = new Requests($this->markup, new Chunks(50, 100_000), static fn (string $text): int => strlen($text) * 2 + 16, contexts: true);
        $this->languages = new CachedValue(Languages::class, 'deepl-icu-i18n-translator.languages', $cache, $cacheTtl);
    }

    /**
     * @throws InvalidArgumentException
     * @throws ProviderExceptionInterface
     * @throws UnexpectedTranslateDirectionException
     */
    public function translate(TranslationRequest $request): TranslationResult
    {
        $languages = $this->languages();
        $source = $request->fromLocale === null ? null : $languages->source($request->fromLocale);
        $target = $languages->target($request->toLocale);

        if ($target === null || ($source === null && $request->fromLocale !== null)) {
            throw new UnexpectedTranslateDirectionException('DeepL does not translate ' . ($request->fromLocale === null ? '' : $request->fromLocale . ' ') . 'into ' . $request->toLocale . '.');
        }

        return $this->requests->translate($request, fn (array $texts, string|null $context): array => array_map(
            static fn (TranslatedText $translation): Answer => new Answer($translation->text, $translation->detectedSourceLanguage === '' ? null : LocaleMatcher::locale($translation->detectedSourceLanguage)),
            $this->client->translate($this->request($texts, $target, $source, $context)),
        ));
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
            glossary: $this->glossary,
        );
    }
}
