<?php

namespace celo4ever\fieldslibrary\services;

use Craft;
use craft\base\ElementInterface;
use craft\base\FieldInterface;
use craft\elements\Entry;
use craft\fields\ContentBlock;
use craft\fields\Matrix;
use celo4ever\fieldslibrary\BaseFields;
use celo4ever\fieldslibrary\fields\AnchorField;
use celo4ever\fieldslibrary\fields\PresetField;
use celo4ever\fieldslibrary\fields\presetfield\PresetValue;
use celo4ever\fieldslibrary\figma\build\DemoContent;
use celo4ever\fieldslibrary\templates\TemplateSlots;

/**
 * Typed, multi-site safe, fail-loud writer for Craft elements, ContentBlocks and Matrix fields.
 * Prevents the two silent seed failures observed on multi-site installs: passing Matrix-shaped payloads into a
 * ContentBlock (leaving fields empty without throwing), and replacing secondary-site Matrix blocks with new1/new2
 * keys instead of updating existing block IDs in place. Always writes through Craft's Element API, never raw SQL.
 *
 * @internal
 */
final class BlockWriter
{
    private const ANCHOR_PATTERN = '/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/iD';

    // Pre:  $handle is a field handle; $fieldClass is its Craft field class FQCN; $value is the payload to assign
    // Post: throws \InvalidArgumentException when $value's shape violates $fieldClass's contract (Matrix vs
    //       ContentBlock, malformed/unknown PresetField uid, or invalid AnchorField slug)
    public static function validateFieldValue(
        string $handle,
        string $fieldClass,
        mixed $value,
        ?string $expectedComponent = null,
        ?\Closure $presetExists = null,
    ): void {
        if ($fieldClass === ContentBlock::class || str_ends_with($fieldClass, '\\ContentBlock')) {
            if (is_array($value) && self::looksLikeMatrix($value)) {
                throw new \InvalidArgumentException("Field '{$handle}' is a ContentBlock, not a Matrix field; pass ['fields' => [...]] instead of Matrix entries.");
            }

            return;
        }

        if ($fieldClass === Matrix::class || str_ends_with($fieldClass, '\\Matrix')) {
            if (is_array($value) && array_key_exists('fields', $value) && !array_key_exists('entries', $value) && !array_key_exists('sortOrder', $value)) {
                throw new \InvalidArgumentException("Field '{$handle}' is a Matrix field; pass ['sortOrder' => [...], 'entries' => [...]].");
            }

            return;
        }

        if ($fieldClass === PresetField::class || str_ends_with($fieldClass, '\\PresetField')) {
            if ($value === null || $value === '') {
                return;
            }
            if (!is_string($value) || (!PresetValue::isUid($value) && TemplateSlots::parse($value) === null)) {
                $shown = is_scalar($value) ? (string) $value : get_debug_type($value);
                throw new \InvalidArgumentException("Field '{$handle}' requires a preset UUID or template slot token, got '{$shown}'.");
            }
            if ($presetExists !== null && PresetValue::isUid($value) && !$presetExists($value, $expectedComponent)) {
                throw new \InvalidArgumentException("Field '{$handle}' received unknown preset '{$value}' for component '" . ($expectedComponent ?? '') . "'.");
            }

            return;
        }

        if ($fieldClass === AnchorField::class || str_ends_with($fieldClass, '\\AnchorField')) {
            if ($value === null || $value === '') {
                return;
            }
            if (!is_string($value) || preg_match(self::ANCHOR_PATTERN, $value) !== 1) {
                $shown = is_scalar($value) ? (string) $value : get_debug_type($value);
                throw new \InvalidArgumentException("Field '{$handle}' requires an anchor slug without '#' or spaces, got '{$shown}'.");
            }
        }
    }

    // Pre:  Craft is bootstrapped; $element has a field layout; $fields maps field handles to values
    // Post: validates every handle, siteId, and field shape fail-loud, then saves $element through Element API;
    //       throws \InvalidArgumentException on bad input or \RuntimeException if Craft refuses to save
    /**
     * @param array<string, mixed> $fields
     */
    public static function writeFields(ElementInterface $element, array $fields, ?int $siteId = null): bool
    {
        if ($siteId !== null && (int) $element->siteId !== $siteId) {
            throw new \InvalidArgumentException("Element siteId ({$element->siteId}) does not match expected siteId ({$siteId}).");
        }
        $layout = $element->getFieldLayout();
        if ($layout === null) {
            throw new \InvalidArgumentException('Element has no field layout.');
        }

        $presetExists = static function (string $uid, ?string $component): bool {
            $preset = BaseFields::presetsService()->getByUid($uid);

            return $preset !== null && ($component === null || $component === '' || $preset->component === $component);
        };

        foreach ($fields as $handle => $value) {
            $field = $layout->getFieldByHandle((string) $handle);
            if (!$field instanceof FieldInterface) {
                throw new \InvalidArgumentException("Unknown field handle '{$handle}' on element layout.");
            }
            $component = $field instanceof PresetField ? $field->component : null;
            self::validateFieldValue((string) $handle, $field::class, $value, $component, $presetExists);
        }

        $element->setFieldValues($fields);
        if (!Craft::$app->getElements()->saveElement($element)) {
            throw new \RuntimeException('Failed to save element: ' . json_encode($element->getErrors(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        }

        return true;
    }

    // Pre:  Craft is bootstrapped; $owner is saved on $siteId (or loaded for $siteId); $matrixHandle is a Matrix field
    //       on $owner; $blocks are entry arrays ({type, enabled?, fields})
    // Post: preserves existing block IDs for $siteId (DemoContent::matrixForSite()), validates every nested block's
    //       fields against its entry type layout, and saves through Element API without clobbering other sites
    /**
     * @param list<array<string, mixed>> $blocks
     */
    public static function writeLocalizedMatrix(Entry $owner, string $matrixHandle, array $blocks, int $siteId): bool
    {
        if ((int) $owner->siteId !== $siteId) {
            throw new \InvalidArgumentException("Owner entry siteId ({$owner->siteId}) does not match target siteId ({$siteId}).");
        }
        $layout = $owner->getFieldLayout();
        $field = $layout?->getFieldByHandle($matrixHandle);
        if (!$field instanceof Matrix) {
            throw new \InvalidArgumentException("Field '{$matrixHandle}' is not a Matrix field on owner entry layout.");
        }

        $existingIds = [];
        $current = $owner->getFieldValue($matrixHandle);
        if (is_object($current) && method_exists($current, 'ids')) {
            /** @var array<int|string> $ids */
            $ids = $current->ids();
            $existingIds = array_values($ids);
        }

        $presetExists = static function (string $uid, ?string $component): bool {
            $preset = BaseFields::presetsService()->getByUid($uid);

            return $preset !== null && ($component === null || $component === '' || $preset->component === $component);
        };
        $entryTypes = [];
        foreach ($field->getEntryTypes() as $entryType) {
            $entryTypes[$entryType->handle] = $entryType;
        }
        foreach ($blocks as $i => $block) {
            $typeHandle = $block['type'] ?? null;
            if (!is_string($typeHandle) || !isset($entryTypes[$typeHandle])) {
                throw new \InvalidArgumentException("Block {$i} in Matrix '{$matrixHandle}' has unknown entry type '" . (is_scalar($typeHandle) ? (string) $typeHandle : get_debug_type($typeHandle)) . "'.");
            }
            $nestedLayout = $entryTypes[$typeHandle]->getFieldLayout();
            $blockFields = $block['fields'] ?? [];
            if (!is_array($blockFields)) {
                throw new \InvalidArgumentException("Block {$i} ('{$typeHandle}') fields must be an array.");
            }
            foreach ($blockFields as $nestedHandle => $nestedValue) {
                $nestedField = $nestedLayout->getFieldByHandle((string) $nestedHandle);
                if (!$nestedField instanceof FieldInterface) {
                    throw new \InvalidArgumentException("Unknown field '{$nestedHandle}' on Matrix block type '{$typeHandle}'.");
                }
                $component = $nestedField instanceof PresetField ? $nestedField->component : null;
                self::validateFieldValue((string) $nestedHandle, $nestedField::class, $nestedValue, $component, $presetExists);
            }
        }

        $owner->setFieldValue($matrixHandle, DemoContent::matrixForSite($blocks, $existingIds));
        if (!Craft::$app->getElements()->saveElement($owner)) {
            throw new \RuntimeException("Failed to save Matrix '{$matrixHandle}': " . json_encode($owner->getErrors(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        }

        return true;
    }

    // Pre:  $value is an array assigned to a ContentBlock field
    // Post: returns true when it carries Matrix payload keys ('entries', 'sortOrder', or 'new1'/'new2'...)
    /**
     * @param array<mixed> $value
     */
    private static function looksLikeMatrix(array $value): bool
    {
        if (array_key_exists('entries', $value) || array_key_exists('sortOrder', $value)) {
            return true;
        }
        foreach (array_keys($value) as $key) {
            if (is_string($key) && preg_match('/^new\d+$/', $key) === 1) {
                return true;
            }
        }

        return false;
    }
}
