<?php

declare(strict_types=1);

namespace EugeneErg\DeepLIcuI18nTranslator\Client;

use EugeneErg\DeepLIcuI18nTranslator\Formality;
use EugeneErg\DeepLIcuI18nTranslator\ModelType;

/**
 * One call of /v2/translate. The texts are XML: tag names of $ignoreTags keep their content untranslated.
 */
final readonly class TranslateRequest
{
    /**
     * @param list<string> $texts
     * @param list<string> $ignoreTags
     * @param string|null $glossary its id; a direction it has no dictionary for is translated without it
     */
    public function __construct(
        public array $texts,
        public string $targetLanguage,
        public string|null $sourceLanguage = null,
        public string|null $context = null,
        public Formality|null $formality = null,
        public ModelType|null $modelType = null,
        public array $ignoreTags = [],
        public string|null $glossary = null,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function body(): array
    {
        $body = [
            'text' => $this->texts,
            'target_lang' => $this->targetLanguage,
            'tag_handling' => 'xml',
            'preserve_formatting' => true,
        ];

        if ($this->sourceLanguage !== null) {
            $body['source_lang'] = $this->sourceLanguage;
        }

        if ($this->context !== null && $this->context !== '') {
            $body['context'] = $this->context;
        }

        if ($this->formality !== null && $this->formality !== Formality::Default) {
            $body['formality'] = $this->formality->value;
        }

        if ($this->modelType !== null) {
            $body['model_type'] = $this->modelType->value;
        }

        if ($this->ignoreTags !== []) {
            $body['ignore_tags'] = $this->ignoreTags;
        }

        if ($this->glossary !== null) {
            $body['glossary_id'] = $this->glossary;
            // by default DeepL refuses the whole request when the glossary has not its direction
            $body['customizations'] = ['on_no_match' => 'skip'];
        }

        return $body;
    }
}
