<?php

declare(strict_types=1);

namespace EugeneErg\DeepLIcuI18nTranslator\Client;

/**
 * A language of DeepL: "DE", "EN-GB", "ZH-HANT".
 */
final readonly class Language
{
    public function __construct(
        public string $code,
        public string $name,
        public bool $supportsFormality = false,
    ) {
    }
}
