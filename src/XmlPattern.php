<?php

declare(strict_types=1);

namespace EugeneErg\DeepLIcuI18nTranslator;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\Variable;

use function count;
use function html_entity_decode;
use function htmlspecialchars;
use function is_string;
use function preg_match;
use function preg_split;

use const ENT_NOQUOTES;
use const ENT_QUOTES;
use const ENT_XML1;
use const PREG_SPLIT_DELIM_CAPTURE;

/**
 * A pattern as the XML DeepL keeps tags of: a variable is an empty tag `<x id="0"/>` that DeepL is told
 * to leave alone (ignore_tags), the text is escaped. DeepL moves the tags where the target language puts
 * the words around them.
 *
 * The answer is read back leniently: what DeepL did to the placeholders is checked by the translator,
 * text by text, so one bad text of a batch fails alone.
 */
final class XmlPattern
{
    public const TAG = 'x';

    private const PLACEHOLDER = '~<x\\s+id\\s*=\\s*["\'](\\d+)["\']\\s*(?:/>|>\\s*</x\\s*>)~';

    /**
     * @param array<string|Variable> $pattern
     */
    public static function encode(array $pattern): string
    {
        $xml = '';

        foreach ($pattern as $part) {
            $xml .= $part instanceof Variable
                ? '<' . self::TAG . ' id="' . $part->value . '"/>'
                : htmlspecialchars($part, ENT_XML1|ENT_NOQUOTES, 'UTF-8');
        }

        return $xml;
    }

    /**
     * @param array<string|Variable> $source the pattern sent: its leading and trailing spaces are kept,
     *                                       a translation does not decide the layout around it
     *
     * @return list<string|Variable>
     */
    public static function decode(string $xml, array $source): array
    {
        $parts = preg_split(self::PLACEHOLDER, $xml, -1, PREG_SPLIT_DELIM_CAPTURE);
        $result = [];

        foreach ($parts === false ? [$xml] : $parts as $position => $part) {
            if ($position % 2 === 1) {
                $result[] = new Variable((int) $part);
            } elseif ($part !== '') {
                $result[] = html_entity_decode($part, ENT_XML1|ENT_QUOTES, 'UTF-8');
            }
        }

        return self::layout($result, $source);
    }

    /**
     * Whether DeepL is needed at all: variables, spaces, digits and punctuation stay as they are.
     *
     * @param array<string|Variable> $pattern
     */
    public static function hasWords(array $pattern): bool
    {
        foreach ($pattern as $part) {
            if (is_string($part) && preg_match('/\\p{L}/u', $part) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<string|Variable> $translated
     * @param array<string|Variable> $source
     *
     * @return list<string|Variable>
     */
    private static function layout(array $translated, array $source): array
    {
        $joined = implode('', array_map(static fn (string|Variable $part): string => $part instanceof Variable ? "\0" : $part, $source));
        preg_match('/\\A(\\s*).*?(\\s*)\\z/su', $joined, $match);
        $leading = $match[1] ?? '';
        $trailing = $match[2] ?? '';

        if ($translated === []) {
            return $leading . $trailing === '' ? [] : [$leading . $trailing];
        }

        $first = $translated[0];
        $translated[0] = is_string($first) ? $leading . ltrim($first) : $first;

        if (!is_string($first) && $leading !== '') {
            array_unshift($translated, $leading);
        }

        $end = count($translated) - 1;
        $final = $translated[$end];

        if (is_string($final)) {
            $translated[$end] = rtrim($final) . $trailing;
        } elseif ($trailing !== '') {
            $translated[] = $trailing;
        }

        return array_values(array_filter($translated, static fn (string|Variable $part): bool => $part !== ''));
    }
}
