<?php

namespace digitalpulsebe\craftmultitranslator\serializers;

use craft\base\Element;
use craft\helpers\Json;
use craft\models\Site;
use digitalpulsebe\craftmultitranslator\base\FieldSerializer;
use digitalpulsebe\craftmultitranslator\MultiTranslator;

/**
 * Supports Vizy 3 (node objects with serializeValue()) and Vizy 4 (immutable VizyDocument).
 */
class Vizy extends FieldSerializer
{
    public function serialize(Element $element, Site $sourceSite, Site $targetSite): mixed
    {
        $value = $element->getFieldValue($this->field->handle);

        if ($this->isVizy4Document($value)) {
            return $this->serializeVizy4($value, $sourceSite, $targetSite);
        }

        return $this->serializeVizy3($element, $value, $sourceSite, $targetSite);
    }

    public function setFieldData(Element $source, Element $target, mixed $value): mixed
    {
        $sourceValue = $source->getFieldValue($this->field->handle);

        if ($this->isVizy4Document($sourceValue)) {
            $data = $this->setFieldDataVizy4($sourceValue, $source, $target, $value);
        } else {
            $data = $this->setFieldDataVizy3($sourceValue, $source, $target, $value);
        }

        return parent::setFieldData($source, $target, $data);
    }

    /**
     * Vizy 4 field values are an immutable verbb\vizy\document\VizyDocument.
     */
    protected function isVizy4Document(mixed $value): bool
    {
        return is_a($value, 'verbb\vizy\document\VizyDocument');
    }

    /**
     * Collect the text of a prose node, keeping the content tree structure.
     */
    public function serializeVizyNode(array $node): array
    {
        $data = [];

        if (isset($node['content']) && is_array($node['content'])) {
            foreach ($node['content'] as $i => $subNode) {
                // go deeper
                $data['content'][$i] = $this->serializeVizyNode($subNode);
            }
        }

        if (!empty($node['text'])) {
            $data['text'] = $node['text'];
        }

        return $data;
    }

    /**
     * Put the translated text back into a prose node, following the content tree structure.
     */
    public function setNodeTranslation($node, $translatedValue = null): array
    {
        if (!empty($translatedValue['text'])) {
            $node['text'] = $translatedValue['text'];
        }

        if (isset($node['content']) && is_array($node['content'])) {
            foreach ($node['content'] as $i => $subNode) {
                $translatedContent = $translatedValue['content'][$i] ?? null;
                $node['content'][$i] = $this->setNodeTranslation($subNode, $translatedContent);
            }
        }

        return $node;
    }

    // Vizy 3
    // =========================================================================

    protected function isVizy3Block(mixed $vizyNode): bool
    {
        return get_class($vizyNode) == 'verbb\vizy\nodes\VizyBlock';
    }

    protected function serializeVizy3(Element $element, mixed $value, Site $sourceSite, Site $targetSite): array
    {
        $nodes = [];
        foreach ($value->all() as $vizyNode) {
            if ($this->isVizy3Block($vizyNode)) {
                $blockElement = $vizyNode->getBlockElement();
                $nodes[] = [
                    'element' => MultiTranslator::getInstance()->translate->serializeElement($blockElement, $sourceSite, $targetSite)
                ];
            } else {
                // process html content in array
                $nodes[] = $this->serializeVizyNode($vizyNode->serializeValue($element));
            }
        }

        return $nodes;
    }

    protected function setFieldDataVizy3(mixed $sourceValue, Element $source, Element $target, mixed $value): array
    {
        $nodes = [];
        foreach ($sourceValue->all() as $nodeIndex => $vizyNode) {
            $translatedNode = $value[$nodeIndex] ?? null;
            if ($translatedNode) {
                if ($this->isVizy3Block($vizyNode)) {
                    $blockElement = $vizyNode->getBlockElement();
                    $this->setBlockElementTranslations($blockElement, $target, $translatedNode);
                    $nodes[] = $vizyNode->serializeValue($blockElement);
                } else {
                    // process html content in array
                    $serializedNode = $vizyNode->serializeValue($source);
                    $nodes[] = $this->setNodeTranslation($serializedNode, $translatedNode);
                }
            }
        }

        return $nodes;
    }

    // Vizy 4
    // =========================================================================

    /**
     * Walk the complete document (all root nodes, including disabled blocks and layouts),
     * so node indexes line up with the document when the translation is set.
     */
    protected function serializeVizy4(mixed $document, Site $sourceSite, Site $targetSite): array
    {
        $nodes = [];
        foreach ($document->toArray()['content'] ?? [] as $i => $node) {
            $nodes[$i] = $this->serializeVizy4Node($document, $node, "content.$i", $sourceSite, $targetSite);
        }

        return $nodes;
    }

    protected function serializeVizy4Node(mixed $document, array $node, string $path, Site $sourceSite, Site $targetSite): array
    {
        if (($node['type'] ?? null) === 'vizyBlock') {
            $block = $document->blockFromNode($node, $path);

            if (!$block->isResolved()) {
                return [];
            }

            return [
                'element' => MultiTranslator::getInstance()->translate->serializeElement($document->blockElement($block), $sourceSite, $targetSite)
            ];
        }

        $data = [];

        // blocks can be nested in layouts and columns, so don't use serializeVizyNode() here
        if (isset($node['content']) && is_array($node['content'])) {
            foreach ($node['content'] as $i => $subNode) {
                $data['content'][$i] = $this->serializeVizy4Node($document, $subNode, "$path.content.$i", $sourceSite, $targetSite);
            }
        }

        if (!empty($node['text'])) {
            $data['text'] = $node['text'];
        }

        return $data;
    }

    /**
     * Vizy 4 only accepts the complete document (type, attrs, content) as a new value.
     */
    protected function setFieldDataVizy4(mixed $document, Element $source, Element $target, mixed $value): array
    {
        $content = $document->toArray()['content'] ?? [];

        // First translate the fields of the block elements. Vizy caches these elements by block uid,
        // so serializing the document afterwards writes the translations to the blocks' fieldSlots.
        foreach ($content as $i => $node) {
            $this->setVizy4BlockTranslations($document, $node, "content.$i", $target, $value[$i] ?? null);
        }

        $envelope = Json::decode($this->field->serializeValue($document, $source));

        foreach ($envelope['content'] ?? [] as $i => $node) {
            $envelope['content'][$i] = $this->setVizy4NodeTranslation($node, $value[$i] ?? null);
        }

        return $envelope;
    }

    protected function setVizy4BlockTranslations(mixed $document, array $node, string $path, Element $target, mixed $translatedNode): void
    {
        if (empty($translatedNode)) {
            return;
        }

        if (($node['type'] ?? null) === 'vizyBlock') {
            $block = $document->blockFromNode($node, $path);

            if ($block->isResolved() && !empty($translatedNode['element'])) {
                $this->setBlockElementTranslations($document->blockElement($block), $target, $translatedNode);
            }

            return;
        }

        if (isset($node['content']) && is_array($node['content'])) {
            foreach ($node['content'] as $i => $subNode) {
                $this->setVizy4BlockTranslations($document, $subNode, "$path.content.$i", $target, $translatedNode['content'][$i] ?? null);
            }
        }
    }

    /**
     * Same as setNodeTranslation(), but leaves blocks untouched: their fieldSlots were already translated.
     */
    protected function setVizy4NodeTranslation(array $node, mixed $translatedValue = null): array
    {
        if (empty($translatedValue) || ($node['type'] ?? null) === 'vizyBlock') {
            return $node;
        }

        if (!empty($translatedValue['text'])) {
            $node['text'] = $translatedValue['text'];
        }

        if (isset($node['content']) && is_array($node['content'])) {
            foreach ($node['content'] as $i => $subNode) {
                $node['content'][$i] = $this->setVizy4NodeTranslation($subNode, $translatedValue['content'][$i] ?? null);
            }
        }

        return $node;
    }

    // Shared
    // =========================================================================

    protected function setBlockElementTranslations(Element $blockElement, Element $target, array $translatedNode): void
    {
        $targetFields = MultiTranslator::getInstance()->translate->setElementFieldsTranslations($blockElement, $target, $translatedNode['element']['fields'] ?? []);
        $blockElement->setFieldValues($targetFields);
    }
}
