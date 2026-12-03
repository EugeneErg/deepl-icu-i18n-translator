<?php

declare(strict_types=1);

namespace EugeneErg\DeepLIcuI18nTranslator\Client;

use EugeneErg\HttpProviderIcuI18nTranslator\Exceptions\InvalidResponseException;
use EugeneErg\HttpProviderIcuI18nTranslator\Exceptions\TransportException;
use EugeneErg\HttpProviderIcuI18nTranslator\Http\HttpJsonClient;
use SensitiveParameter;

use function count;
use function is_array;
use function is_bool;
use function is_string;
use function rtrim;
use function str_ends_with;

/**
 * The DeepL API v2: translations and languages. A key of the free plan (ending in ":fx") goes to
 * api-free.deepl.com, any other to api.deepl.com, unless a base URL is given.
 */
final readonly class DeepLClient
{
    private HttpJsonClient $http;

    private string $baseUrl;

    public function __construct(
        HttpJsonClient $http,
        #[SensitiveParameter]
        private string $authKey,
        string|null $baseUrl = null,
    ) {
        $this->http = $http->named('DeepL');
        $this->baseUrl = rtrim($baseUrl ?? (str_ends_with($authKey, ':fx') ? 'https://api-free.deepl.com' : 'https://api.deepl.com'), '/');
    }

    /**
     * @return list<TranslatedText> in the order of the texts
     *
     * @throws InvalidResponseException
     * @throws TransportException
     */
    public function translate(TranslateRequest $request): array
    {
        $answer = $this->http->post($this->baseUrl . '/v2/translate', $request->body(), $this->headers());
        $translations = $answer['translations'] ?? null;

        if (!is_array($translations) || count($translations) !== count($request->texts)) {
            throw new InvalidResponseException('DeepL answered ' . (is_array($translations) ? count($translations) : 'no') . ' translations for ' . count($request->texts) . ' texts.');
        }

        $result = [];

        foreach ($translations as $translation) {
            $text = is_array($translation) ? $translation['text'] ?? null : null;
            $detected = is_array($translation) ? $translation['detected_source_language'] ?? '' : '';

            if (!is_string($text) || !is_string($detected)) {
                throw new InvalidResponseException('DeepL answered a translation without a text.');
            }

            $result[] = new TranslatedText($text, $detected);
        }

        return $result;
    }

    /**
     * @return list<Language>
     *
     * @throws InvalidResponseException
     * @throws TransportException
     */
    public function languages(LanguageType $type): array
    {
        $answer = $this->http->get($this->baseUrl . '/v2/languages?type=' . $type->value, $this->headers());
        $result = [];

        foreach ($answer as $language) {
            $code = is_array($language) ? $language['language'] ?? null : null;

            if (!is_array($language) || !is_string($code)) {
                throw new InvalidResponseException('DeepL answered a language without a code.');
            }

            $name = $language['name'] ?? '';
            $formality = $language['supports_formality'] ?? false;
            $result[] = new Language($code, is_string($name) ? $name : '', is_bool($formality) && $formality);
        }

        return $result;
    }

    /**
     * @return array<string, string>
     */
    private function headers(): array
    {
        return ['Authorization' => 'DeepL-Auth-Key ' . $this->authKey];
    }
}
