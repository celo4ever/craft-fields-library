<?php

use craft\base\Field;
use celo4ever\fieldslibrary\fields\EntriesSourceDropdownField;
use yii\db\Schema;

// EntriesSourceDropdownField (fl_entries_source): a section handle or nothing, on the Craft 5 field API, so
// its input goes through Field::getInputHtml() and Craft's defineInputHtml event.

describe('EntriesSourceDropdownField', function () {
    it('stores a section handle as a short string, or nothing', function () {
        $field = new EntriesSourceDropdownField(['handle' => 'fl_entries_source', 'name' => 'Source']);

        expect(EntriesSourceDropdownField::dbType())->toBe(Schema::TYPE_STRING)
            ->and(EntriesSourceDropdownField::phpType())->toBe('string|null')
            ->and($field->normalizeValue('flPosts', null))->toBe('flPosts')
            ->and($field->normalizeValue('', null))->toBeNull()
            ->and($field->normalizeValue(null, null))->toBeNull();
    });

    it('renders its input through the Craft 5 inputHtml() hook, leaving getInputHtml() and its event to Field', function () {
        $input = new ReflectionMethod(EntriesSourceDropdownField::class, 'inputHtml');

        expect($input->getDeclaringClass()->getName())->toBe(EntriesSourceDropdownField::class)
            ->and($input->isProtected())->toBeTrue()
            ->and((new ReflectionMethod(EntriesSourceDropdownField::class, 'getInputHtml'))->getDeclaringClass()->getName())->toBe(Field::class)
            ->and(method_exists(EntriesSourceDropdownField::class, 'getContentColumnType'))->toBeFalse();
    });
});
