<?php

namespace digitalpulsebe\craftmultitranslator\services;

use Craft;
use craft\base\Component;
use craft\base\Element;
use craft\base\FieldInterface;
use craft\commerce\elements\Product;
use craft\commerce\elements\Variant;
use craft\elements\Asset;
use craft\elements\ContentBlock;
use craft\elements\Entry;
use craft\enums\PropagationMethod;
use craft\errors\ElementNotFoundException;
use craft\errors\InvalidElementException;
use craft\errors\UnsupportedSiteException;
use craft\models\Section;
use craft\models\Site;
use digitalpulsebe\craftmultitranslator\base\FieldSerializer;
use digitalpulsebe\craftmultitranslator\events\ElementTranslationEvent;
use digitalpulsebe\craftmultitranslator\events\FieldTranslationEvent;
use digitalpulsebe\craftmultitranslator\events\RegisterApiProvidersEvent;
use digitalpulsebe\craftmultitranslator\events\RegisterSerializersEvent;
use digitalpulsebe\craftmultitranslator\helpers\ElementHelper;
use digitalpulsebe\craftmultitranslator\helpers\SerializerHelper;
use digitalpulsebe\craftmultitranslator\MultiTranslator;
use digitalpulsebe\craftmultitranslator\providers\DeeplProvider;
use digitalpulsebe\craftmultitranslator\providers\GoogleProvider;
use digitalpulsebe\craftmultitranslator\providers\GoogleV3Provider;
use digitalpulsebe\craftmultitranslator\providers\OpenAiProvider;
use digitalpulsebe\craftmultitranslator\providers\Provider;
use digitalpulsebe\craftmultitranslator\serializers\Matrix as MatrixSerializer;
use digitalpulsebe\craftmultitranslator\serializers\Hyper as HyperSerializer;
use digitalpulsebe\craftmultitranslator\serializers\Text as TextSerializer;
use digitalpulsebe\craftmultitranslator\serializers\RichText as RichTextSerializer;
use digitalpulsebe\craftmultitranslator\serializers\Table as TableSerializer;
use digitalpulsebe\craftmultitranslator\serializers\EtherSeo as EtherSeoSerializer;
use digitalpulsebe\craftmultitranslator\serializers\Seomatic as SeomaticSerializer;
use digitalpulsebe\craftmultitranslator\serializers\Vizy as VizySerializer;
use digitalpulsebe\craftmultitranslator\serializers\ContentBlock as ContentBlockSerializer;
use digitalpulsebe\craftmultitranslator\serializers\Link as LinkSerializer;
use digitalpulsebe\craftmultitranslator\serializers\Linkit as LinkitSerializer;
use Illuminate\Support\Arr;
use Throwable;
use yii\base\Exception;
use yii\base\InvalidConfigException;
use yii\web\ForbiddenHttpException;

class TranslateService extends Component
{
    public const EVENT_BEFORE_ELEMENT_TRANSLATION = 'beforeElementTranslation';
    public const EVENT_AFTER_ELEMENT_TRANSLATION = 'afterElementTranslation';
    public const EVENT_BEFORE_FIELD_TRANSLATION = 'beforeFieldTranslation';
    public const EVENT_AFTER_FIELD_TRANSLATION = 'afterFieldTranslation';
    public const EVENT_REGISTER_SERIALIZERS = 'registerTranslationSerializers';
    public const EVENT_REGISTER_API_PROVIDERS = 'registerApiProviders';

    static array $matrixFields = [
        'craft\fields\Matrix',
        'benf\neo\Field',
        'verbb\supertable\fields\SuperTableField',
    ];

    protected array $serializers = [];
    protected array $providers = [];

    public function init(): void
    {
        parent::init();

        $this->registerSerializerClasses();
    }

    /**
     * @param Element $source
     * @param Site $sourceSite
     * @param Site $targetSite
     * @param bool $isRootElement - whether this is the root element of the source entry
     * @param array|null $fieldHandles - only translate these fields
     * @return Element|null
     * @throws ElementNotFoundException
     * @throws Exception
     * @throws Throwable
     * @throws InvalidConfigException
     */
    public function translateElement(Element $source, Site $sourceSite, Site $targetSite, bool $isRootElement = true, array $fieldHandles = null): ?Element
    {
        if (!$this->onBeforeElementTranslation($source, $sourceSite, $targetSite, $isRootElement)) {
            return null;
        }

        $serializedElementFields = $this->serializeElement($source, $sourceSite, $targetSite);

        if ($isRootElement) {
            // only matrix blocks need the id
            unset($serializedElementFields['id']);
        }

        if ($fieldHandles) {
            // only serialize the fields we need to translate
            $serializedElementFields = [
                'fields' => array_filter($serializedElementFields['fields'], function ($fieldData, $fieldHandle) use ($fieldHandles) {
                    return in_array($fieldHandle, $fieldHandles);
                }, ARRAY_FILTER_USE_BOTH)
            ];
        }

        $translatedValues = $this->translateValues($serializedElementFields, $sourceSite, $targetSite);

        // find or create target (destination)
        $targetElement = $this->findTargetElement($source, $targetSite->id);
        $this->setElementTranslation($source, $targetElement, $translatedValues);

        $revisionNotes = Craft::t('multi-translator', 'Translated by Multi Translator from "{source}" ({sourceLang}) to "{target}" ({targetLang}).', [
            'source' => $sourceSite->name,
            'sourceLang' => $sourceSite->getLocale()->getLanguageID(),
            'target' => $targetSite->name,
            'targetLang' => $targetSite->getLocale()->getLanguageID(),
        ]);
        $draftName = Craft::t('multi-translator', 'Translated Draft ({sourceLang}->{targetLang})', [
            'sourceLang' => $sourceSite->getLocale()->getLanguageID(),
            'targetLang' => $targetSite->getLocale()->getLanguageID(),
        ]);

        if (!$this->onAfterElementTranslation($source, $targetElement, $sourceSite, $targetSite, $isRootElement)) {
            return null;
        }

        if ($targetElement instanceof Entry && $targetElement->getIsDraft()) {
            // only Entries can have drafts
            \Craft::$app->drafts->saveElementAsDraft($targetElement, null, $draftName, $revisionNotes);
        } elseif ($isRootElement && $targetElement instanceof Entry && $targetElement->id && $this->getProviderSettings()->getSaveAsDraft()) {
            // (a new nested entry is saved right away, it can't be drafted before it exists)
            // only Entries can have drafts
            $targetElement = \Craft::$app->drafts->createDraft($targetElement, null, $draftName, $revisionNotes);
            $this->setElementTranslation($source, $targetElement, $translatedValues);
            \Craft::$app->elements->saveElement($targetElement);
        } else {
            $targetElement->setRevisionNotes($revisionNotes);
            \Craft::$app->elements->saveElement($targetElement);
        }

        if ($source instanceof Product) {
            // translate each variant too;
            // read settings to include disabled variants
            $includeDisabled = $this->getProviderSettings()->getTranslateDisabledVariants();
            foreach ($source->getVariants($includeDisabled) as $variant) {
                $this->translateElement($variant, $sourceSite, $targetSite);
            }
        }

        if (MultiTranslator::getInstance()->getSettings()->debug) {
            MultiTranslator::log([
                'settings' => MultiTranslator::getInstance()->getSettings(),
                'providerSettings' => $this->getProviderSettings()->asArrayForLogs(),
                'fields' => array_map(function (FieldInterface $field) {
                    return [
                        'handle' => $field->handle,
                        'class' => get_class($field),
                        'translationMethod' => $field->translationMethod,
                        'propagationMethod' => $field->propagationMethod ?? null,
                    ];
                }, $source->fieldLayout->getCustomFields()),
                'sourceSiteLanguage' => $sourceSite->language,
                'targetSiteLanguage' => $targetSite->language,
                'propagationMethod' => $source?->section->propagationMethod ?? null,
                'sourceEntry' => ['id' => $source->id, 'siteId' => $source->siteId, 'draft' => $source->getIsDraft()],
                'targetElement' => ['id' => $targetElement->id, 'siteId' => $targetElement->siteId, 'draft' => $targetElement->getIsDraft()],
                'serializedElementFields' => $serializedElementFields,
                'translatedValues' => $translatedValues,
            ]);
        }

        if (!empty($targetElement->errors)) {
            MultiTranslator::error([
                'message' => 'Validation errors while saving.',
                'errors' => $targetElement->errors,
                'translatedValues' => $translatedValues,
                'sourceEntry' => ['id' => $source->id, 'siteId' => $source->siteId],
                'targetElement' => ['id' => $targetElement->id, 'siteId' => $targetElement->siteId],
            ]);
        }

        return $targetElement;
    }

    /**
     * Translate all string values of a (nested) array with the configured provider, in as few requests as possible.
     * Keys and structure are kept, empty and non-string values are returned untouched.
     * Keys must not contain dots: nested values are addressed by their dot path.
     *
     * @param array $values e.g. ['title' => '...', 'fields' => ['body' => '...']]
     * @return array the same structure with translated values
     */
    public function translateValues(array $values, Site $sourceSite, Site $targetSite): array
    {
        if ($this->getApiProvider()?->supportsNativeArrayTranslation()) {
            return $this->translateSerializedFieldsAsArray($values, $sourceSite, $targetSite);
        }

        return $this->translateSerializedFieldsAsHtml($values, $sourceSite, $targetSite);
    }

    /**
     * Create an batches of serialized html and translate them with the provider
     * @return array
     */
    private function translateSerializedFieldsAsHtml(array $serializedElementFields, Site $sourceSite, Site $targetSite)
    {
        // make one document of original content, in batches
        $originalHtmls = SerializerHelper::serializeToHtmlChuncks($serializedElementFields);

        // translate each batch
        $translatedHtmls = array_map(function ($originalHtml) use ($sourceSite, $targetSite) {
            return $this->translateText($sourceSite->language, $targetSite->language, $originalHtml);
        }, $originalHtmls);

        // unserialize the translated content
        return SerializerHelper::unserializeHtmlChuncks($translatedHtmls);
    }

    /**
     * Translate an element's serialized fields via a provider's native array translation
     * support: flattens the field data into independent values (no markup), chunks them
     * to stay within the provider's per-request limits, and reassembles the translated
     * values into the original nested field structure.
     * @return array
     */
    private function translateSerializedFieldsAsArray(array $serializedElementFields, Site $sourceSite, Site $targetSite): array
    {
        $dottedSerializedElementFields = Arr::dot($serializedElementFields);

        // only keep non-empty rows to pass to the provider
        $translatableRows = Arr::where($dottedSerializedElementFields, function ($value) {
            return is_string($value) && !empty($value);
        });

        if (empty($translatableRows)) {
            return $serializedElementFields;
        }

        $translatedRows = [];

        foreach (SerializerHelper::chunkArray($translatableRows, $this->getApiProvider()) as $chunk) {
            // only translate values
            $translatedTexts = $this->getApiProvider()->translateArray($sourceSite->language, $targetSite->language, array_values($chunk));
            // combine with the keys again
            $translatedRows += array_combine(array_keys($chunk), $translatedTexts);
        }

        // combine with original to restore empty values
        return Arr::undot(array_merge($dottedSerializedElementFields, $translatedRows));
    }

    /**
     * Serialize an element for translation
     * @param Element $source
     * @param Site $sourceSite
     * @param Site $targetSite
     * @return array
     * @throws InvalidConfigException
     */
    public function serializeElement(Element $source, Site $sourceSite, Site $targetSite): array
    {
        $disabledFields = $this->getProviderSettings()->getDisabledFieldHandles();

        // we need this id to map matrix blocks
        $serialized['id'] = $source->id;

        if ($source->title && $source->getIsTitleTranslatable() && !in_array('title', $disabledFields)) {
            $serialized['title'] = $source->title;
        }

        if ($source instanceof Asset && $source->alt && $source->getVolume()->altTranslationMethod !== 'none') {
            // assets can have a translatable alt field
            $serialized['alt'] = $source->alt;
        }

        $serialized['fields'] = $this->serializeElementFields($source, $sourceSite, $targetSite);

        return $serialized;
    }

    /**
     * Serialize all translatable fields of an element
     * @param Element|ContentBlock $element
     * @param Site $sourceSite
     * @param Site $targetSite
     * @return array
     */
    public function serializeElementFields(Element|ContentBlock $element, Site $sourceSite, Site $targetSite): array
    {
        return ElementHelper::getElementTranslatableFields($element)
            ->filter(function ($field)  {
                return isset($this->serializers[get_class($field)]);
            })
            ->map(function ($field) use ($element, $sourceSite, $targetSite) {
                $serializer = $this->getSerializer($field);

                if ($serializer) {

                    $onBeforeFieldTranslationEvent = $this->onBeforeFieldTranslation($element, $field, $sourceSite, $targetSite);

                    if (!$onBeforeFieldTranslationEvent->isValid) {
                        return null;
                    }

                    return $serializer->serialize($element, $sourceSite, $targetSite);
                }

                return null;
            })
            ->all()
        ;
    }

    /**
     * Get the serializer for a field
     * @param FieldInterface $field
     * @return FieldSerializer|null
     */
    public function getSerializer(FieldInterface $field): ?FieldSerializer
    {
        $fieldClass = get_class($field);
        $serializerClass = $this->serializers[$fieldClass] ?? null;

        if ($serializerClass) {
            return new $serializerClass($field);
        }

        return null;
    }

    /**
     * Set the translation values on an element
     * @param Element $source
     * @param Element $target
     * @param array|null $translatedValues
     */
    public function setElementTranslation(Element $source, Element $target, array $translatedValues = null): void
    {
        if (isset($translatedValues['title'])) {
            $target->title = $translatedValues['title'];

            // the slug of a single is fixed, never regenerate it from the translated title
            $isSingle = $target instanceof Entry && $target->getSection()?->type === Section::TYPE_SINGLE;

            if ($target->slug && !$isSingle && $this->getProviderSettings()->getResetSlug()) {
                $target->slug = null;
            }
        }

        if (isset($translatedValues['alt'])) {
            // assets can have a translatable alt field
            $target->alt = $translatedValues['alt'];
        }

        if (isset($translatedValues['fields'])) {
            $target->setFieldValues($this->setElementFieldsTranslations($source, $target, $translatedValues['fields']));
        }
    }

    /**
     * Set the translated field values on the fields of an element
     * @param Element $source
     * @param Element $target
     * @param $translatedFieldValues
     * @return array
     */
    public function setElementFieldsTranslations(Element $source, Element $target, $translatedFieldValues): array
    {
        return ElementHelper::getElementTranslatableFields($source)
            ->filter(function ($field) use ($translatedFieldValues) {
                return !empty($translatedFieldValues[$field->handle] ?? null);
            })
            ->map(function ($field) use ($source, $target, $translatedFieldValues) {
                $serializer = $this->getSerializer($field);
                $fieldData = $translatedFieldValues[$field->handle] ?? null;
                return $serializer?->setFieldData($source, $target, $fieldData);
            })
            ->all()
        ;
    }

    /**
     * Find the target element in the target site for a source element
     * @param Element $source
     * @param int $targetSiteId
     * @return Element
     */
    public function findTargetElement(Element $source, int $targetSiteId): Element
    {
        if ($source instanceof Product) {
            return ElementHelper::one(Product::class, $source->id, $targetSiteId);
        } elseif ($source instanceof Asset) {
            return ElementHelper::one(Asset::class, $source->id, $targetSiteId);
        } elseif ($source instanceof Variant) {
            return Variant::find()->status(null)->id($source->id)->siteId($targetSiteId)->one();
        } else {
            return $this->findTargetEntry($source, $targetSiteId);
        }
    }

    /**
     * Find the target entry in the target site for a source entry
     * @param Entry $source
     * @param int $targetSiteId
     * @return Entry
     * @throws ElementNotFoundException
     * @throws Exception
     * @throws Throwable
     * @throws InvalidElementException
     * @throws UnsupportedSiteException
     * @throws ForbiddenHttpException
     */
    public function findTargetEntry(Entry $source, int $targetSiteId): Entry
    {
        $targetEntry = ElementHelper::one(Entry::class, $source->id, $targetSiteId);

        if (empty($targetEntry)) {
            // we need to create one for this target site
            if ($source->fieldId && !$source->getSection()) {
                // nested entry (e.g. Matrix block) that doesn't exist in the target site: add it as a new block
                $targetEntry = $this->createNestedEntryForSite($source, $targetSiteId);
            } elseif ($source?->section?->propagationMethod == PropagationMethod::Custom) {
                // create for site first, but keep enabled status
                $sitesEnabled = $source->getEnabledForSite();
                if (is_array($sitesEnabled) && !isset($sitesEnabled[$targetSiteId])) {
                    $sitesEnabled[$targetSiteId] = $source->enabledForSite;
                } else {
                    $sitesEnabled = [
                        $source->site->id => $source->enabledForSite,
                        $targetSiteId => $source->enabledForSite,
                    ];
                }

                $source->setEnabledForSite($sitesEnabled);

                if ($source->getIsDraft()) {
                    Craft::$app->drafts->saveElementAsDraft($source);
                } else {
                    Craft::$app->elements->saveElement($source);
                }

                $this->resetNeoFieldQueries($source);

                $targetEntry = ElementHelper::one(Entry::class, $source->id, $targetSiteId);
            } elseif ($source?->section?->propagationMethod == PropagationMethod::All) {
                // it should have been there, so propagate
                $targetEntry = Craft::$app->elements->propagateElement($source, $targetSiteId, false);
            } else {
                // todo find a way to duplicate drafts
                $targetEntry = Craft::$app->elements->duplicateElement($source, ['siteId' => $targetSiteId]);
            }
        }

        return $targetEntry;
    }

    /**
     * Create a copy of a nested entry (Matrix block) in the owner of the target site, e.g. when the Matrix field's
     * propagation method is "Only save entries to the site they were created in". The new entry is added after the
     * existing entries of that owner; its values are copied from the source and overwritten by the translation.
     *
     * @throws ElementNotFoundException when the owner doesn't exist in the target site
     */
    public function createNestedEntryForSite(Entry $source, int $targetSiteId): Entry
    {
        $owner = $source->getOwner();
        $targetOwner = $owner ? Craft::$app->getElements()->getElementById($owner->id, get_class($owner), $targetSiteId) : null;

        if (!$targetOwner) {
            throw new ElementNotFoundException(Craft::t('multi-translator', 'The owner of this block doesn\'t exist in the target site.'));
        }

        $targetEntry = new Entry();
        $targetEntry->fieldId = $source->fieldId;
        $targetEntry->typeId = $source->typeId;
        $targetEntry->setPrimaryOwner($targetOwner);
        $targetEntry->setOwner($targetOwner);
        $targetEntry->siteId = $targetSiteId;
        $targetEntry->enabled = $source->enabled;
        $targetEntry->setEnabledForSite($source->getEnabledForSite());
        $targetEntry->title = $source->title;
        // copy all values, the translatable ones are overwritten afterwards (nested blocks are created as new ones)
        $targetEntry->setFieldValues($source->getSerializedFieldValues());

        return $targetEntry;
    }

    /**
     * Whether the entry has any saved, unapplied drafts.
     */
    public function hasUnappliedDrafts(Entry $entry): bool
    {
        $query = Entry::find()
            ->drafts()
            ->provisionalDrafts(false)
            ->draftOf($entry)
            ->status(null);

        if ($entry->getSection()?->propagationMethod === PropagationMethod::None) {
            $query->siteId($entry->siteId);
        } else {
            $query->site('*');
        }

        return $query->exists();
    }

    /**
     * Saving an element rebuilds its Neo block structure and deletes the old one. Neo block queries remember the
     * structure id they found on their first run, so a query that already ran on this instance would return blocks
     * without a level afterwards, and all nested blocks would end up at the root level when translated.
     * Replace the field values by fresh queries, so the next read looks up the current structure.
     */
    private function resetNeoFieldQueries(Element $element): void
    {
        foreach ($element->getFieldLayout()?->getCustomFields() ?? [] as $field) {
            if (get_class($field) === 'benf\neo\Field') {
                $element->setFieldValue($field->handle, null);
            }
        }
    }

    /**
     * Translate text (or HTML) using the configured provider
     * @param string|null $sourceLocale
     * @param string|null $targetLocale
     * @param string|null $text
     * @return string|null
     */
    public function translateText(string $sourceLocale = null, string $targetLocale = null, string $text = null): ?string
    {
        if ($this->getProviderSettings()->getDetectSourceLanguage()) {
            $sourceLocale = null;
        }

        return $this->getApiProvider()->translate($sourceLocale, $targetLocale, $text);
    }

    /**
     * Return all registered translation provider instances keyed by handle.
     * Third-party plugins may add their own provider classes via EVENT_REGISTER_API_SERVICES
     * on TranslateService::class.
     *
     * @return Provider[] keyed by handle string
     */
    public function getApiProviders(): array
    {
        if (!empty($this->providers)) {
            return $this->providers;
        }

        $providerClasses = [
            DeeplProvider::class,
            GoogleProvider::class,
            GoogleV3Provider::class,
            OpenAiProvider::class,
        ];

        if ($this->hasEventHandlers(self::EVENT_REGISTER_API_PROVIDERS)) {
            $event = new RegisterApiProvidersEvent(['providers' => $providerClasses]);
            $this->trigger(self::EVENT_REGISTER_API_PROVIDERS, $event);
            $providerClasses = $event->providers;
        }

        $providerRecord = $this->getProviderSettings();
        $this->providers = [];
        foreach ($providerClasses as $class) {
            $handle = $class::getHandle();
            $this->providers[$handle] = Craft::createObject([
                'class' => $class,
                'settings' => $providerRecord->getProviderSettings($handle),
            ]);
        }

        return $this->providers;
    }

    /**
     * Get the configured translation provider instance.
     */
    public function getApiProvider(): ?Provider
    {
        $handle = $this->getProviderSettings()->getTranslationProvider();
        $providers = $this->getApiProviders();
        return $providers[$handle] ?? null;
    }

    /**
     * Get the configured translation provider instance.
     */
    public function getApiProviderByHandle($handle): ?Provider
    {
        $providers = $this->getApiProviders();
        return $providers[$handle] ?? null;
    }

    public function onBeforeElementTranslation(Element $source, Site $sourceSite, Site $targetSite, bool $isRootElement): bool
    {
        $event = new ElementTranslationEvent([
            'sourceElement' => $source,
            'sourceSite' => $sourceSite,
            'targetSite' => $targetSite,
            'isRootElement' => $isRootElement,
        ]);

        $this->trigger(self::EVENT_BEFORE_ELEMENT_TRANSLATION, $event);

        return $event->isValid;
    }

    public function onAfterElementTranslation(Element $source, Element $target, Site $sourceSite, Site $targetSite, bool $isRootElement = true): bool
    {
        $event = new ElementTranslationEvent([
            'sourceElement' => $source,
            'targetElement' => $target,
            'sourceSite' => $sourceSite,
            'targetSite' => $targetSite,
            'isRootElement' => $isRootElement,
        ]);

        $this->trigger(self::EVENT_AFTER_ELEMENT_TRANSLATION, $event);

        return $event->isValid;
    }

    public function onBeforeFieldTranslation(Element $source, FieldInterface $field, Site $sourceSite, Site $targetSite): FieldTranslationEvent
    {
        $event = new FieldTranslationEvent([
            'sourceElement' => $source,
            'field' => $field,
            'sourceSite' => $sourceSite,
            'targetSite' => $targetSite,
        ]);

        $this->trigger(self::EVENT_BEFORE_FIELD_TRANSLATION, $event);

        return $event;
    }

    /**
     * @param Element $source
     * @param FieldInterface $field
     * @param Site $sourceSite
     * @param Site $targetSite
     * @param mixed $translatedValue
     * @return mixed translated value, possibly overridden on event handle
     */
    public function onAfterFieldTranslation(Element $source, FieldInterface $field, Site $sourceSite, Site $targetSite, mixed $translatedValue): mixed
    {
        $event = new FieldTranslationEvent([
            'sourceElement' => $source,
            'field' => $field,
            'sourceSite' => $sourceSite,
            'targetSite' => $targetSite,
            'translatedValue' => $translatedValue,
        ]);

        $this->trigger(self::EVENT_AFTER_FIELD_TRANSLATION, $event);

        return $event->translatedValue;
    }

    protected function getProviderSettings(): \digitalpulsebe\craftmultitranslator\records\ProviderSettings
    {
        return MultiTranslator::getInstance()->settingsService->getProviderSettings();
    }

    private function registerSerializerClasses(): void
    {
        foreach (static::$matrixFields as $fieldClass) {
            $this->serializers[$fieldClass] = MatrixSerializer::class;
        }

        $this->serializers['craft\fields\PlainText'] = TextSerializer::class;
        $this->serializers['craft\redactor\Field'] = RichTextSerializer::class;
        $this->serializers['craft\ckeditor\Field'] = RichTextSerializer::class;
        $this->serializers['abmat\tinymce\Field'] = RichTextSerializer::class;
        $this->serializers['verbb\hyper\fields\HyperField'] = HyperSerializer::class;
        $this->serializers['craft\fields\Table'] = TableSerializer::class;
        $this->serializers['craft\fields\ContentBlock'] = ContentBlockSerializer::class;
        $this->serializers['craft\fields\Link'] = LinkSerializer::class;
        $this->serializers['presseddigital\linkit\fields\LinkitField'] = LinkitSerializer::class;
        $this->serializers['ether\seo\fields\SeoField'] = EtherSeoSerializer::class;
        $this->serializers['nystudio107\seomatic\fields\SeoSettings'] = SeomaticSerializer::class;
        $this->serializers['verbb\vizy\fields\VizyField'] = VizySerializer::class;
        $this->serializers['verbb\doxter\fields\Doxter'] = TextSerializer::class;

        // trigger event to add custom serializers
        $event = new RegisterSerializersEvent([
            'serializers' => $this->serializers,
        ]);

        $this->trigger(self::EVENT_REGISTER_SERIALIZERS, $event);

        $this->serializers = $event->serializers;
    }
}
