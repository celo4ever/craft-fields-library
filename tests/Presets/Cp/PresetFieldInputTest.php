<?php

use celo4ever\fieldslibrary\fields\PresetField;
use celo4ever\fieldslibrary\tests\Presets\Support\ArrayPresetLookup;

// The PresetField input (docs/specs/P4-CONTRACTS.md §7.5, EI E94, Q28): the plain select stays the form field
// and the no-JS fallback; the wrapper's data-fl-preset-picker JSON (PresetField::pickerData()) feeds the
// thumbnail combobox of the editor build's 'picker' entry. Only inputHtml changed: the stored value, the
// options and the validation are P3's (tests/Presets/PresetFieldTest.php).

const FL_PFI_URLS = ['preview' => '/admin/fields-library/preview', 'editor' => '/admin/fields-library/presets'];
const FL_PFI_LABELS = ['none' => 'None', 'missing' => 'Missing preset ({uid})', 'search' => 'Search presets', 'empty' => 'No presets match.', 'choose' => 'Choose a preset', 'edit' => 'Edit preset', 'default' => 'Default'];

// Pre:  none
// Post: returns a lookup over the shipped presets, with the content and nav variant labels
function fl_pfi_lookup(): ArrayPresetLookup
{
    return ArrayPresetLookup::shipped([
        'content' => ['standard' => 'Standard', 'card' => 'Card'],
        'nav' => ['start' => 'Logo and links start', 'center' => 'Links center', 'end' => 'Links and CTA end'],
    ]);
}

describe('PresetField::pickerData', function () {
    it('lists a single-variant component in select order, ungrouped, with the value and URLs', function () {
        $uid = fl_pfi_lookup()->uid('hero', 'split');
        $data = PresetField::pickerData('hero', $uid, fl_pfi_lookup(), FL_PFI_URLS, FL_PFI_LABELS);

        expect(array_keys($data))->toBe(['component', 'value', 'options', 'grouped', 'missing', 'fallback', 'urls', 'labels', 'context'])
            ->and($data['context'])->toBeNull()
            ->and(PresetField::pickerData('hero', $uid, fl_pfi_lookup(), FL_PFI_URLS, FL_PFI_LABELS, ['value' => 'entry:1', 'slot' => '11'])['context'])->toBe(['value' => 'entry:1', 'slot' => '11'])
            ->and(PresetField::pageContext(null))->toBeNull()
            ->and($data['component'])->toBe('hero')
            ->and($data['value'])->toBe($uid)
            ->and($data['grouped'])->toBeFalse()
            ->and($data['missing'])->toBeNull()
            ->and(array_column($data['options'], 'name'))->toBe(['Split', 'Centered', 'Full Screen'])
            ->and(array_keys($data['options'][0]))->toBe(['uid', 'name', 'handle', 'variant', 'variantLabel', 'isDefault'])
            ->and($data['options'][0]['variantLabel'])->toBe('Default')
            ->and($data['urls'])->toBe(FL_PFI_URLS)
            ->and($data['labels'])->toBe(FL_PFI_LABELS);
    });

    it('groups a multi-variant component by variant in manifest order, like the select', function () {
        $data = PresetField::pickerData('entries', null, fl_pfi_lookup(), FL_PFI_URLS, FL_PFI_LABELS);

        expect($data['grouped'])->toBeTrue()
            ->and(array_map(static fn (array $o): array => [$o['name'], $o['variantLabel']], $data['options']))->toBe([
                ['Blog Cards', 'Cards'],
                ['Portfolio Grid', 'Portfolio'],
                ['Featured + Grid', 'Featured'],
            ]);
    });

    it('keeps a value that is no preset of the component as missing', function () {
        $foreign = fl_pfi_lookup()->uid('cta', 'text-left');
        $data = PresetField::pickerData('nav', $foreign, fl_pfi_lookup(), FL_PFI_URLS, FL_PFI_LABELS);

        expect($data['missing'])->toBe($foreign)
            ->and(in_array($foreign, array_column($data['options'], 'uid'), true))->toBeFalse();
    });

    it('names the default preset an empty value draws, and none for a style, whose empty value takes its block preset\'s', function () {
        $hero = PresetField::pickerData('hero', null, fl_pfi_lookup(), FL_PFI_URLS, FL_PFI_LABELS);
        $card = PresetField::pickerData('testimonials-card', null, fl_pfi_lookup(), FL_PFI_URLS, FL_PFI_LABELS);
        $default = array_values(array_filter($hero['options'], static fn (array $o): bool => $o['isDefault']))[0];

        expect($hero['fallback'])->toBe($default['uid'])
            ->and($card['fallback'])->toBeNull()
            ->and(PresetField::pickerData(null, null, fl_pfi_lookup(), FL_PFI_URLS, FL_PFI_LABELS)['fallback'])->toBeNull();
    });

    it('offers no thumbnails or edit links when the URLs are null, and nothing without a component', function () {
        $data = PresetField::pickerData(null, null, fl_pfi_lookup(), ['preview' => null, 'editor' => null], FL_PFI_LABELS);

        expect($data['options'])->toBe([])
            ->and($data['urls'])->toBe(['preview' => null, 'editor' => null]);
    });
});

describe('PresetField input template', function () {
    it('wraps the unchanged select in the picker element', function () {
        $template = file_get_contents(dirname(__DIR__, 3) . '/src/templates/_components/fieldtypes/PresetField/input.twig');
        $source = file_get_contents(dirname(__DIR__, 3) . '/src/fields/PresetField.php');

        expect(PresetField::INPUT_TEMPLATE)->toBe('fields-library/_components/fieldtypes/PresetField/input')
            ->and(PresetField::PICKER_ENTRY)->toBe('picker')
            ->and($template)->toContain('<div class="fl-preset-picker" data-fl-preset-picker="{{ picker|json_encode|e(\'html_attr\') }}">')
            ->and($template)->toContain('{{ select }}')
            // inputHtml still renders the P3 select: same name, id and options as before
            ->and($source)->toContain("'name' => \$this->handle,")
            ->and($source)->toContain("'id' => \$this->getInputId(),")
            ->and($source)->toContain('$options = PresetValue::options(')
            ->and($source)->toContain("Craft::\$app->getUser()->checkPermission('accessPlugin-fields-library')");
    });
});
