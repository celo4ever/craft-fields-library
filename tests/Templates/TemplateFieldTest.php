<?php

use craft\fieldlayoutelements\CustomField;
use craft\fieldlayoutelements\entries\EntryTitleField;
use celo4ever\fieldslibrary\fields\TemplateField;
use celo4ever\fieldslibrary\install\PageTemplateUpgrade;

// The page's Template field (docs/specs/PAGE-TEMPLATES.md §4.6, plugin schema 2.27.0): a template's uid or nothing, and its
// place after the title in the page entry type's layout, which the 2.27.0 migration writes on an installed site.

// Pre:  $elements are layout element items
// Post: returns a page entry type item whose one layout's first tab holds $elements, then a second tab
function fl_tfd_entry_type(array $elements): array
{
    return ['handle' => 'fl_engine_module', 'fieldLayouts' => ['layout-1' => ['tabs' => [
        ['name' => 'Content', 'elements' => $elements],
        ['name' => 'SEO', 'elements' => [['type' => CustomField::class, 'fieldUid' => 'seo-field', 'uid' => 'seo-element']]],
    ]]]];
}

it('keeps a template\'s uid and nothing else, and stores it as a plain string that no site translates', function () {
    $field = new TemplateField(['handle' => TemplateField::HANDLE]);

    expect($field->normalizeValue(' 77777777-7777-4777-8777-777777777777 ', null))->toBe('77777777-7777-4777-8777-777777777777')
        ->and($field->normalizeValue('', null))->toBeNull()
        ->and($field->normalizeValue('free', null))->toBeNull()
        ->and($field->normalizeValue(7, null))->toBeNull()
        ->and(TemplateField::dbType())->toBe('string')
        ->and(TemplateField::configItem())->toMatchArray(['handle' => 'fl_page_template', 'translationMethod' => 'none', 'type' => TemplateField::class]);
});

it('places the field right after the page\'s title, in its first tab', function () {
    $title = ['type' => EntryTitleField::class, 'uid' => 'title'];
    $sections = ['type' => CustomField::class, 'fieldUid' => 'sections-field', 'uid' => 'sections'];
    $updated = PageTemplateUpgrade::withField(fl_tfd_entry_type([$title, $sections]));

    expect(array_column($updated['fieldLayouts']['layout-1']['tabs'][0]['elements'], 'uid'))->toBe(['title', TemplateField::ELEMENT_UID, 'sections'])
        ->and($updated['fieldLayouts']['layout-1']['tabs'][0]['elements'][1])->toMatchArray(['fieldUid' => TemplateField::UID, 'type' => CustomField::class, 'required' => false])
        ->and($updated['fieldLayouts']['layout-1']['tabs'][1])->toBe(fl_tfd_entry_type([])['fieldLayouts']['layout-1']['tabs'][1]);
});

it('places it first in a layout without a title, and leaves alone a layout that holds it already or no layout', function () {
    $sections = ['type' => CustomField::class, 'fieldUid' => 'sections-field', 'uid' => 'sections'];
    $placed = PageTemplateUpgrade::withField(fl_tfd_entry_type([$sections]));

    expect(array_column($placed['fieldLayouts']['layout-1']['tabs'][0]['elements'], 'uid'))->toBe([TemplateField::ELEMENT_UID, 'sections'])
        ->and(PageTemplateUpgrade::withField($placed))->toBeNull()
        ->and(PageTemplateUpgrade::withField(['handle' => 'fl_engine_module', 'fieldLayouts' => []]))->toBeNull();
});

it('hides a linked page\'s New buttons and drag handles in its Sections and modules fields, in either view mode, and nothing inside a block', function () {
    $css = TemplateField::lockedCss(['fl_sections_engine', 'fl_modules_engine', '']);

    expect($css)->toContain('[data-attribute="fl_sections_engine"] > .input > * > .nested-element-cards > .flex-inline')
        ->and($css)->toContain('[data-attribute="fl_modules_engine"] > .input > .matrix-field > .buttons')
        ->and($css)->toContain('[data-attribute="fl_modules_engine"] > .input > .matrix-field > .blocks > .matrixblock > .actions > .move-btn')
        ->and(substr_count($css, '[data-attribute='))->toBe(10)
        ->and($css)->toEndWith("{\n  display: none !important;\n}");
});
