<?php

declare(strict_types=1);

namespace EugeneErg\DeepLIcuI18nTranslator\Client;

final readonly class TranslatedText
{
    /**
     * @param string $detectedSourceLanguage a DeepL source code ("EN"), also when the source was given
     */
    public function __construct(
        public string $text,
        public string $detectedSourceLanguage,
    ) {
    }
}
