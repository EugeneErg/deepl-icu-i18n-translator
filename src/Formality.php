<?php

declare(strict_types=1);

namespace EugeneErg\DeepLIcuI18nTranslator;

/**
 * How formal the translation is, for the target languages that tell (German "Sie" or "du"). The prefer_
 * values fall back to the default where a language does not tell; the others are sent only to such
 * languages, so neither fails on the rest.
 */
enum Formality: string
{
    case Default = 'default';
    case More = 'more';
    case Less = 'less';
    case PreferMore = 'prefer_more';
    case PreferLess = 'prefer_less';
}
