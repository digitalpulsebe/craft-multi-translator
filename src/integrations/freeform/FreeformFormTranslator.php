<?php

namespace digitalpulsebe\craftmultitranslator\integrations\freeform;

use Craft;
use craft\models\Site;
use digitalpulsebe\craftmultitranslator\MultiTranslator;
use Solspace\Freeform\Attributes\Property\Property;
use Solspace\Freeform\Bundles\Attributes\Property\PropertyProvider;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Records\Form\FormFieldRecord;
use Solspace\Freeform\Records\Form\FormPageRecord;
use Solspace\Freeform\Records\FormRecord;
use Solspace\Freeform\Records\FormTranslationRecord;

/**
 * Translates the texts of a Freeform form into the per-site translations Freeform stores in
 * {{%freeform_forms_translations}} (one JSON row per form and site), the same ones that are edited in the
 * "Translations" mode of the form builder:
 *
 * { "form": { "general": {...}, "behavior": {...} },
 *   "fields": { "<field uid>": { "label": "...", "optionConfiguration": { "options": [{ "value": "", "label": "" }] } } },
 *   "pages": { "<page uid>": { "label": "...", "submitLabel": "..." } } }
 */
class FreeformFormTranslator
{
    public const TYPE_FORM = 'form';
    public const TYPE_FIELDS = 'fields';
    public const TYPE_PAGES = 'pages';

    /**
     * Input types of #[Translatable] properties that hold text. The other translatable properties are settings
     * that may differ per site (colors, dates, asset sources, templates, ...) and are never sent to the provider.
     */
    private const TEXT_INPUT_TYPES = ['string', 'textarea', 'wysiwyg', 'codeEditor'];

    /**
     * Translatable text inputs that don't hold human readable text.
     */
    private const SKIPPED_PROPERTIES = [
        'handle',
        'pattern',
        'forceLocale',
        'returnUrl',
        'saveRedirectUrl',
        'redirectSuccess',
        'redirectFailed',
        'amount',
        'currency',
        'addButtonMarkup',
        'removeButtonMarkup',
    ];

    private const OPTIONS_PROPERTY = 'optionConfiguration';

    private const PAGE_BUTTON_PROPERTIES = ['submitLabel', 'backLabel', 'saveLabel'];

    /**
     * Translate all texts of a form from the source site to the target site.
     * Existing translations of the target site are overwritten, other sites are left untouched.
     *
     * @param bool $enableTranslations switch on the form's "Enable Translations" setting when it is off
     * @return int the number of translated texts
     */
    public function translate(Form $form, Site $sourceSite, Site $targetSite, bool $enableTranslations = false): int
    {
        $strings = $this->collect($form, $sourceSite);

        if (empty($strings)) {
            return 0;
        }

        $translated = MultiTranslator::getInstance()->translate->translateValues(
            ['strings' => array_column($strings, 'text')],
            $sourceSite,
            $targetSite
        )['strings'] ?? [];

        $count = $this->apply($form, $targetSite, $strings, $translated, $enableTranslations);

        if (MultiTranslator::getInstance()->getSettings()->debug) {
            MultiTranslator::log([
                'freeformForm' => ['id' => $form->getId(), 'handle' => $form->getHandle()],
                'sourceSiteLanguage' => $sourceSite->language,
                'targetSiteLanguage' => $targetSite->language,
                'strings' => $strings,
                'translated' => $translated,
            ]);
        }

        return $count;
    }

    /**
     * All translatable texts of a form, as text in the source site: its translation when the source site has one,
     * otherwise the text of the form builder.
     *
     * @return array<int, array{type: string, namespace: string, property: string, optionValue: ?string, text: string}>
     */
    public function collect(Form $form, Site $sourceSite): array
    {
        $sourceTranslations = $this->getStoredTranslations($form, $sourceSite);
        $propertyProvider = Craft::$container->get(PropertyProvider::class);
        $strings = [];

        $add = function (string $type, string $namespace, string $property, mixed $text, ?string $optionValue = null) use (&$strings, $sourceTranslations) {
            $translation = $sourceTranslations->{$type}->{$namespace}->{$property} ?? null;

            if ($optionValue !== null) {
                $translation = $this->findOptionLabel($translation, $optionValue);
            }

            if (is_string($translation) && trim($translation) !== '') {
                $text = $translation;
            }

            if (!$this->isTranslatableText($text)) {
                return;
            }

            // keyed by path: a property can be listed more than once
            $strings[implode("\0", [$type, $namespace, $property, $optionValue ?? ''])] = [
                'type' => $type,
                'namespace' => $namespace,
                'property' => $property,
                'optionValue' => $optionValue,
                'text' => $text,
            ];
        };

        // form settings
        $settings = $form->getSettings();
        foreach (['general' => $settings->getGeneral(), 'behavior' => $settings->getBehavior()] as $namespace => $settingsGroup) {
            foreach ($propertyProvider->getEditableProperties($settingsGroup) as $property) {
                if ($this->isTextProperty($property)) {
                    $add(self::TYPE_FORM, $namespace, $property->handle, $settingsGroup->{$property->handle} ?? null);
                }
            }
        }

        // fields
        $fieldRecords = FormFieldRecord::find()->where(['formId' => $form->getId()])->orderBy(['id' => SORT_ASC])->all();
        foreach ($fieldRecords as $fieldRecord) {
            if (!$fieldRecord->type || !class_exists($fieldRecord->type)) {
                continue;
            }

            $metadata = json_decode($fieldRecord->metadata ?? '');

            foreach ($propertyProvider->getEditableProperties($fieldRecord->type) as $property) {
                if ($property->handle === self::OPTIONS_PROPERTY && $this->isUsableProperty($property)) {
                    // only options of a custom source have their own labels; element and predefined sources don't
                    $configuration = $metadata->{self::OPTIONS_PROPERTY} ?? null;
                    if (($configuration->source ?? null) !== 'custom') {
                        continue;
                    }

                    foreach ($configuration->options ?? [] as $option) {
                        if (isset($option->value) && is_scalar($option->value)) {
                            $add(self::TYPE_FIELDS, $fieldRecord->uid, self::OPTIONS_PROPERTY, $option->label ?? null, (string) $option->value);
                        }
                    }
                } elseif ($this->isTextProperty($property)) {
                    $add(self::TYPE_FIELDS, $fieldRecord->uid, $property->handle, $metadata->{$property->handle} ?? $property->value);
                }
            }
        }

        // pages: tab label and buttons
        $pageRecords = FormPageRecord::find()->where(['formId' => $form->getId()])->orderBy(['order' => SORT_ASC])->all();
        foreach ($pageRecords as $pageRecord) {
            if (!$pageRecord->uid) {
                continue;
            }

            $add(self::TYPE_PAGES, $pageRecord->uid, 'label', $pageRecord->label);

            $buttons = json_decode($pageRecord->metadata ?? '')->buttons ?? null;
            foreach (self::PAGE_BUTTON_PROPERTIES as $handle) {
                $add(self::TYPE_PAGES, $pageRecord->uid, $handle, $buttons->{$handle} ?? null);
            }
        }

        return array_values($strings);
    }

    /**
     * Store the translated texts in the target site's translations of the form.
     *
     * @param array $strings the result of collect()
     * @param array $translated translated texts, with the same keys as $strings
     * @return int the number of stored texts
     */
    public function apply(Form $form, Site $targetSite, array $strings, array $translated, bool $enableTranslations = false): int
    {
        $stored = $this->getStoredTranslations($form, $targetSite);
        $count = 0;

        foreach ($strings as $i => $string) {
            $text = $translated[$i] ?? null;

            if (!is_string($text) || trim($text) === '') {
                continue;
            }

            $typeTranslations = $this->objectProperty($stored, $string['type']);
            $namespaceTranslations = $this->objectProperty($typeTranslations, $string['namespace']);

            if ($string['optionValue'] !== null) {
                $configuration = $this->objectProperty($namespaceTranslations, $string['property']);
                $this->setOptionLabel($configuration, $string['optionValue'], $text);
            } else {
                $namespaceTranslations->{$string['property']} = $text;
            }

            $count++;
        }

        if ($count === 0) {
            return 0;
        }

        Craft::$app->getDb()->transaction(function () use ($form, $targetSite, $stored, $enableTranslations) {
            if ($enableTranslations && !FreeformIntegration::isTranslationsEnabled($form)) {
                $this->enableTranslations($form);
            }

            $record = FormTranslationRecord::findOne(['formId' => $form->getId(), 'siteId' => $targetSite->id]) ?? new FormTranslationRecord();
            $record->formId = $form->getId();
            $record->siteId = $targetSite->id;
            $record->translations = json_encode($stored, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

            if (!$record->save()) {
                throw new \RuntimeException(Craft::t('multi-translator', 'Could not save the translations of form {form}: {errors}', [
                    'form' => $form->getHandle(),
                    'errors' => json_encode($record->getErrors()),
                ]));
            }
        });

        $translationsService = Freeform::getInstance()->translations;
        if (method_exists($translationsService, 'clearFormCache')) {
            // Freeform >= 5.19
            $translationsService->clearFormCache($form->getId());
        }

        return $count;
    }

    /**
     * Switch on the "Enable Translations" setting of the form.
     */
    private function enableTranslations(Form $form): void
    {
        $record = FormRecord::findOne($form->getId());
        $metadata = json_decode($record?->metadata ?? '');

        if (!is_object($metadata)) {
            throw new \RuntimeException(Craft::t('multi-translator', 'Could not enable translations for form {form}.', ['form' => $form->getHandle()]));
        }

        $general = $this->objectProperty($metadata, 'general');
        $general->translations = true;

        $record->metadata = json_encode($metadata, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $record->save(false, ['metadata']);
    }

    private function getStoredTranslations(Form $form, Site $site): \stdClass
    {
        $record = FormTranslationRecord::findOne(['formId' => $form->getId(), 'siteId' => $site->id]);
        $translations = $record ? json_decode($record->translations) : null;

        return $translations instanceof \stdClass ? $translations : new \stdClass();
    }

    /**
     * Get a nested object, created when missing (an empty JSON object can be decoded as an empty array).
     */
    private function objectProperty(\stdClass $parent, string $key): \stdClass
    {
        if (!($parent->{$key} ?? null) instanceof \stdClass) {
            $parent->{$key} = new \stdClass();
        }

        return $parent->{$key};
    }

    private function findOptionLabel(mixed $configuration, string $value): ?string
    {
        foreach ($configuration->options ?? [] as $option) {
            if ($value === (string) ($option->value ?? '') && is_string($option->label ?? null)) {
                return $option->label;
            }
        }

        return null;
    }

    private function setOptionLabel(\stdClass $configuration, string $value, string $label): void
    {
        $options = is_array($configuration->options ?? null) ? $configuration->options : [];

        foreach ($options as $option) {
            if (is_object($option) && $value === (string) ($option->value ?? '')) {
                $option->label = $label;
                $configuration->options = $options;

                return;
            }
        }

        $options[] = (object) ['value' => $value, 'label' => $label];
        $configuration->options = $options;
    }

    private function isUsableProperty(Property $property): bool
    {
        return $property->translatable
            && $property->visible
            && !$property->disabled
            && $property->matchesEdition();
    }

    private function isTextProperty(Property $property): bool
    {
        return $this->isUsableProperty($property)
            && in_array($property->type, self::TEXT_INPUT_TYPES, true)
            && !in_array($property->handle, self::SKIPPED_PROPERTIES, true);
    }

    /**
     * Non-empty text without Twig (Twig code would break when translated) that is not a code-like value,
     * e.g. placeholders like "ORD-12345", "https://" or "you@example.com".
     */
    private function isTranslatableText(mixed $text): bool
    {
        if (!is_string($text) || str_contains($text, '{{') || str_contains($text, '{%')) {
            return false;
        }

        $plainText = trim(strip_tags($text));

        if ($plainText === '') {
            return false;
        }

        // a single "word" with digits, @, : or / is a code, url or email address
        return preg_match('/\s/u', $plainText) || !preg_match('/[\d@:\/]/', $plainText);
    }
}
