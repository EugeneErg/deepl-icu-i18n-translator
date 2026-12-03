<?php

declare(strict_types=1);

namespace EugeneErg\DeepLIcuI18nTranslator\Client;

enum LanguageType: string
{
    case Source = 'source';
    case Target = 'target';
}
