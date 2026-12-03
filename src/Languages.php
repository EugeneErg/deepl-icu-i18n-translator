<?php

declare(strict_types=1);

namespace EugeneErg\DeepLIcuI18nTranslator;

use EugeneErg\DeepLIcuI18nTranslator\Client\Language;
use EugeneErg\HttpProviderIcuI18nTranslator\Languages\LocaleMatcher;
use Locale;

use function array_keys;
use function array_values;
use function strtoupper;

/**
 * The languages of DeepL and the ICU locales they are for.
 *
 * A source is a language ("EN"). A target may be a variant: the locale's script or region picks it where
 * DeepL has it ("zh_Hant" → "ZH-HANT", "pt_BR" → "PT-BR", "en_GB" → "EN-GB"), else the plain language,
 * else DeepL's usual variant of it ("en" → "EN-US", "pt" → "PT-PT"); Chinese is "ZH-HANS" unless traditional.
 */
final readonly class Languages
{
    private LocaleMatcher $matcher;

    /**
     * @var array<string, Language>
     */
    private array $sources;

    /**
     * @var array<string, Language>
     */
    private array $targets;

    /**
     * @param list<Language> $sources
     * @param list<Language> $targets
     */
    public function __construct(array $sources, array $targets)
    {
        $this->sources = self::byCode($sources);
        $this->targets = self::byCode($targets);
        $this->matcher = new LocaleMatcher(['en' => 'EN-US', 'pt' => 'PT-PT']);
    }

    /**
     * @param list<Language> $languages
     *
     * @return array<string, Language>
     */
    private static function byCode(array $languages): array
    {
        $result = [];

        foreach ($languages as $language) {
            $result[strtoupper($language->code)] = $language;
        }

        return $result;
    }

    /**
     * @return list<Language>
     */
    public function sources(): array
    {
        return array_values($this->sources);
    }

    /**
     * @return list<Language>
     */
    public function targets(): array
    {
        return array_values($this->targets);
    }

    /**
     * A source is a language only: "en_GB" and "zh_Hant" are "EN" and "ZH".
     */
    public function source(string $locale): string|null
    {
        return $this->matcher->match(Locale::getPrimaryLanguage($locale) ?? $locale, array_keys($this->sources));
    }

    public function target(string $locale): Language|null
    {
        $code = $this->matcher->match($locale, array_keys($this->targets));

        return $code === null ? null : $this->targets[$code];
    }
}
