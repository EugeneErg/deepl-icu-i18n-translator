<?php

declare(strict_types=1);

namespace EugeneErg\DeepLIcuI18nTranslator;

use EugeneErg\DeepLIcuI18nTranslator\Client\Language;
use Locale;

use function array_values;
use function in_array;
use function strtolower;
use function strtoupper;

/**
 * The languages of DeepL and the ICU locales they are for.
 *
 * A source is a language ("EN"). A target may be a variant: the locale's script or region picks it where
 * DeepL has it ("zh_Hant" → "ZH-HANT", "pt_BR" → "PT-BR", "en_GB" → "EN-GB"), else the plain language,
 * else DeepL's usual variant of it ("en" → "EN-US", "pt" → "PT-PT", "zh" → "ZH-HANS").
 */
final readonly class Languages
{
    /**
     * The variant a target falls back to when DeepL has no plain code for its language.
     */
    private const DEFAULT_VARIANTS = ['EN' => 'EN-US', 'PT' => 'PT-PT', 'ZH' => 'ZH-HANS'];

    /**
     * Regions written in traditional Chinese.
     */
    private const TRADITIONAL = ['TW', 'HK', 'MO'];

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
    }

    /**
     * The ICU locale of a DeepL code ("EN" → "en", "PT-BR" → "pt_BR", "ZH-HANT" → "zh_Hant").
     */
    public static function locale(string $code): string
    {
        return Locale::canonicalize(strtolower($code)) ?? strtolower($code);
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

    private static function language(string $locale): string
    {
        return strtoupper(Locale::getPrimaryLanguage($locale) ?? $locale);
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

    public function source(string $locale): string|null
    {
        $language = self::language($locale);

        return isset($this->sources[$language]) ? $language : null;
    }

    public function target(string $locale): Language|null
    {
        $language = self::language($locale);
        $script = strtoupper(Locale::getScript($locale) ?? '');
        $region = strtoupper(Locale::getRegion($locale) ?? '');

        if ($language === 'ZH' && $script === '' && in_array($region, self::TRADITIONAL, true)) {
            $script = 'HANT';
        }

        foreach ([$script === '' ? null : "{$language}-{$script}", $region === '' ? null : "{$language}-{$region}", $language, self::DEFAULT_VARIANTS[$language] ?? null] as $code) {
            if ($code !== null && isset($this->targets[$code])) {
                return $this->targets[$code];
            }
        }

        return null;
    }
}
