<?php

namespace celo4ever\fieldslibrary\fields;

use Craft;
use craft\base\ElementInterface;
use craft\base\Field;
use craft\helpers\Cp;
use yii\db\Schema;

/**
 * The section an Entries block lists (fl_entries_source, render\resolvers\EntriesResolver): a select of the
 * site's sections that stores the chosen section's handle, or nothing.
 */
class EntriesSourceDropdownField extends Field
{
    // Pre:  none
    // Post: returns the field type's name in the CP
    public static function displayName(): string
    {
        return Craft::t('fields-library', 'Entries Source');
    }

    // Pre:  none
    // Post: returns the field type's CP icon, the one of Craft's own Entries field
    public static function icon(): string
    {
        return 'newspaper';
    }

    // Pre:  none
    // Post: returns the PHP type of a normalized value
    public static function phpType(): string
    {
        return 'string|null';
    }

    // Pre:  none
    // Post: returns the content type: a short string (a section handle)
    public static function dbType(): string
    {
        return Schema::TYPE_STRING;
    }

    // Pre:  none
    // Post: returns the section handle as a string, or null for no value or ''
    public function normalizeValue(mixed $value, ?ElementInterface $element): mixed
    {
        return $value !== null && $value !== '' ? (string) $value : null;
    }

    // Pre:  CP request
    // Post: returns the select of every section by name, its value the section handle, after a blank
    //       "Select a section…" choice; labelled by the field's label
    protected function inputHtml(mixed $value, ?ElementInterface $element, bool $inline): string
    {
        $options = [['label' => Craft::t('fields-library', 'Select a section…'), 'value' => '']];
        foreach (Craft::$app->getEntries()->getAllSections() as $section) {
            $options[] = ['label' => $section->name, 'value' => $section->handle];
        }

        return Cp::selectHtml([
            'id' => $this->getInputId(),
            'describedBy' => $this->describedBy,
            'name' => $this->handle,
            'value' => $value ?? '',
            'options' => $options,
            'labelledBy' => $this->getLabelId(),
        ]);
    }
}
