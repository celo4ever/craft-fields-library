<?php

use celo4ever\fieldslibrary\css\LayerOrder;
use celo4ever\fieldslibrary\forms\FormieParts;
use celo4ever\fieldslibrary\forms\FormieProvider;
use celo4ever\fieldslibrary\forms\FormProvider;

// Formie's adapter for a preset's form parts (docs/integrations/FORMS-PRESET-LOOK.md): FormieParts maps the neutral
// parts onto Formie 4's theme config slots, and FormieProvider declares Formie's cascade layers. None of Formie's slot
// keys, field type keys, mirrored defaults or layer names is an API of ours, so these tests pin each one against the
// installed Formie.

// Pre:  verbb/formie is installed (a dev dependency of the plugin)
// Post: returns the path of Formie's src/ directory
function fl_fp_formie(): string
{
    return dirname(__DIR__, 2) . '/vendor/verbb/formie/src';
}

// Pre:  $file is a front-end CSS file Formie's own FrontendAsset bundle publishes (formie-base.css, formie-theme.css)
// Post: returns its real path on the installed Formie: web/assets/frontend/dist/css/<file> (4.0.5 and earlier,
//       always layered) or, once Formie made cascade layers opt-in (4.0.6+, FrontendAsset's useCssLayers switch,
//       config/formie.php requires them on — docs/integrations/FORMIE-WITH-FIELDS-LIBRARY.md), the layered/ variant
function fl_fp_frontend_css(string $file): string
{
    $dist = fl_fp_formie() . '/web/assets/frontend/dist';
    $layered = "{$dist}/layered/css/{$file}";

    return is_file($layered) ? $layered : "{$dist}/css/{$file}";
}

// Pre:  as fl_fp_formie()
// Post: returns every Formie field class, short name => [theme config key, [input tag, input type] or null], each
//       through its parents as Formie resolves them: a themeConfigKey() of its own or a parent's, else its short name
//       camel-cased, and the first fieldInput slot of its own or a parent's
function fl_fp_fields(): array
{
    $classes = [];
    foreach ([...glob(fl_fp_formie() . '/fields/*.php'), ...glob(fl_fp_formie() . '/fields/subfields/*.php')] as $file) {
        $source = (string) file_get_contents($file);
        if (preg_match('/^(?:final |abstract )?class (\w+) extends (\w+)/m', $source, $class) !== 1) {
            continue;
        }
        $key = preg_match("/function themeConfigKey\\(\\): string\\s*\\{\\s*return '(\\w+)';/", $source, $k) === 1 ? $k[1] : null;
        $input = null;
        if (preg_match("/\\\$key === 'fieldInput'\\)\\s*\\{(.{0,600}?)SlotTag::make\\('(\\w+)'\\)(.{0,400})/s", $source, $slot) === 1) {
            // 'type' is usually a plain literal, but SingleLineText's own also falls back to one from an override
            // (a password field on a login form): either way, the literal at the end of the expression is its type.
            $input = [$slot[2], preg_match("/'type'\\s*=>\\s*(?:.*?\\?:\\s*)?'(\\w+)'/s", $slot[3], $type) === 1 ? $type[1] : null];
        }
        $classes[$class[1]] = ['parent' => $class[2], 'key' => $key, 'input' => $input];
    }
    $fields = [];
    foreach (array_keys($classes) as $name) {
        [$key, $input] = [null, null];
        for ($at = $name; isset($classes[$at]); $at = $classes[$at]['parent']) {
            $key ??= $classes[$at]['key'];
            $input ??= $classes[$at]['input'];
        }
        $fields[$name] = [$key ?? lcfirst($name), $input];
    }

    return $fields;
}

// Pre:  as fl_fp_fields()
// Post: returns the theme config keys of the fields whose input is of $kind: 'text' (a text-like <input>), 'select',
//       'textarea' or 'choice' (a checkbox or radio <input>), sorted
function fl_fp_keys(string $kind): array
{
    $keys = [];
    foreach (fl_fp_fields() as [$key, $input]) {
        $of = match (true) {
            $input === null => null,
            $input[0] === 'input' && in_array($input[1], ['text', 'email', 'tel', 'number', 'password'], true) => 'text',
            $input[0] === 'input' && in_array($input[1], ['checkbox', 'radio'], true) => 'choice',
            in_array($input[0], ['select', 'textarea'], true) => $input[0],
            default => null,
        };
        if ($of === $kind) {
            $keys[] = $key;
        }
    }
    sort($keys);

    return $keys;
}

// Formie's widget fields, which keep its look: the date picker's parts, the calculation's read-only result and the
// survey's grid.
const FL_FP_WIDGETS = [
    'calculations', 'dateAmPmDropdown', 'dateAmPmNumber', 'dateDate', 'dateDayDropdown', 'dateDayNumber', 'dateDropdown',
    'dateHourDropdown', 'dateHourNumber', 'dateMinuteDropdown', 'dateMinuteNumber', 'dateMonthDropdown', 'dateMonthNumber',
    'dateNumber', 'dateSecondDropdown', 'dateSecondNumber', 'dateTime', 'dateYearDropdown', 'dateYearNumber', 'survey',
];

describe('FormieParts', function () {
    it('dresses every installed field whose input is a text field, a select, a text area or a choice, but the widgets', function () {
        $listed = static function (array $list): array {
            sort($list);

            return $list;
        };
        $without = static fn (array $keys): array => array_values(array_diff($keys, FL_FP_WIDGETS));

        expect(fl_fp_fields())->not->toBe([])
            ->and($without(fl_fp_keys('text')))->toBe($listed(FormieParts::TEXT_TYPES))
            ->and($without(fl_fp_keys('select')))->toBe($listed(FormieParts::SELECT_TYPES))
            ->and($without(fl_fp_keys('textarea')))->toBe($listed(FormieParts::TEXTAREA_TYPES))
            ->and($without(fl_fp_keys('choice')))->toBe($listed(FormieParts::CHOICE_TYPES));
    });

    it('keeps Formie\'s own classes on every slot its script dresses in the browser', function () {
        $browser = json_decode((string) file_get_contents(fl_fp_formie() . '/config/browser-theme-state.json'), true, 512, JSON_THROW_ON_ERROR);

        foreach (FormieParts::MIRRORED as $slot => $classes) {
            expect($browser)->toHaveKey($slot)
                ->and(array_diff($browser[$slot]['classes'], explode(' ', $classes)))->toBe([], $slot);
        }
    });

    it('maps every part to slots, a typed part to each field type\'s own, never the generic fieldInput', function () {
        $paths = array_merge(...array_map(static fn (string $part): array => array_column(FormieParts::slots($part), 0), FormProvider::PARTS));

        foreach (FormProvider::PARTS as $part) {
            expect(FormieParts::slots($part))->not->toBe([], $part);
        }
        expect($paths)->not->toContain('fieldInput')
            ->and(array_column(FormieParts::slots('input'), 0))->toBe(array_map(static fn (string $type): string => "{$type}.fieldInput", FormieParts::TEXT_TYPES))
            ->and(array_column(FormieParts::slots('option'), 0))->toBe(['checkboxes.fieldOptionLabel', 'radioButtons.fieldOptionLabel', 'agree.fieldOptionLabel'])
            // The buttons ending the last row and those below the rows are two places, each its own slot.
            ->and(FormieParts::slots('rowButtons'))->toBe([['rowSubmitButton', true]])
            ->and(FormieParts::slots('buttons'))->toBe([['buttonContainer', true]]);
    });

    it('writes a part\'s classes and hooks on its slots, Formie\'s own first on a mirrored one, and leaves an empty part out', function () {
        $hooks = ['data-fl-node' => 'form.error', 'data-fl-server' => true];
        $config = FormieParts::themeConfig([
            'label' => ['classes' => 'text-[var(--fl-neutral-700)]', 'attributes' => []],
            'error' => ['classes' => 'font-bold', 'attributes' => $hooks],
            'field' => ['classes' => 'gap-y-2', 'attributes' => ['data-fl-node' => 'form.field']],
            'select' => ['classes' => 'rounded-none', 'attributes' => []],
            'required' => ['classes' => '', 'attributes' => []],
        ]);

        expect($config['fieldLabel'])->toBe(['class' => 'text-[var(--fl-neutral-700)]'])
            ->and($config['fieldError'])->toBe(['class' => 'formie-field-error font-bold'] + $hooks)
            ->and($config['fieldLayout'])->toBe(['class' => 'gap-y-2', 'data-fl-node' => 'form.field'])
            ->and($config['fieldContent'])->toBe(['class' => 'gap-y-2'])
            ->and($config['dropdown'])->toBe(['fieldInput' => ['class' => 'rounded-none']])
            ->and($config['addressCountry']['fieldInput'])->toBe(['class' => 'rounded-none'])
            ->and($config)->not->toHaveKey('fieldRequired')
            ->and(FormieParts::themeConfig([]))->toBe([
                'rowSubmitButton' => ['data-fl-form-inline' => true],
                'checkboxes' => ['fieldInput' => ['data-fl-choice' => true]],
                'radioButtons' => ['fieldInput' => ['data-fl-choice' => true]],
                'agree' => ['fieldInput' => ['data-fl-choice' => true]],
            ]);
    });

    it('marks a choice\'s own control, which Formie renders right before the option\'s label, whatever the preset styles', function () {
        $config = FormieParts::themeConfig(['option' => ['classes' => 'fl-text-body-sm', 'attributes' => ['data-fl-node' => 'form.option']]]);

        foreach (FormieParts::CHOICE_TYPES as $type) {
            expect($config[$type]['fieldInput'])->toBe([FormProvider::CHOICE_MARK => true], $type)
                ->and($config[$type]['fieldOptionLabel'])->toBe(['class' => 'fl-text-body-sm fl-plugin-leading', 'data-fl-node' => 'form.option'], $type);
        }
        // The option's look under Option focus reads the control just before it (FormProvider::CHOICE_MARK): in each of
        // Formie's choice templates (radioButtons' is radio.html), every option holds its control, then its label.
        foreach (['radio', 'checkboxes', 'agree'] as $template) {
            $source = (string) file_get_contents(fl_fp_formie() . "/templates/_special/form-template/fields/{$template}.html");
            $options = preg_match_all("/\\{%\\s*fieldtag 'fieldOption'\\s*%\\}/", $source);
            $ordered = preg_match_all("/\\{%\\s*fieldtag 'fieldOption'\\s*%\\}\\s*\\{\\{\\s*fieldtag\\('fieldInput'(?:,\\s*\\{[^}]*\\})?\\)\\s*\\}\\}\\s*\\{%\\s*fieldtag 'fieldOptionLabel'\\s*%\\}/", $source);
            expect($options)->toBeGreaterThan(0, $template)
                ->and($ordered)->toBe($options, $template);
        }
    });

    it('marks the inline submit for the runtime to line up with its field, whether or not the preset styles it', function () {
        $styled = FormieParts::themeConfig(['rowButtons' => ['classes' => 'sm:pt-[30px]', 'attributes' => ['data-fl-node' => 'form.rowButtons']]]);

        expect($styled['rowSubmitButton'])->toBe(['class' => 'sm:pt-[30px]', 'data-fl-node' => 'form.rowButtons', 'data-fl-form-inline' => true])
            ->and(FormieParts::themeConfig(['label' => ['classes' => 'font-bold', 'attributes' => []]])['rowSubmitButton'])->toBe(['data-fl-form-inline' => true]);
    });

    it('marks a text part with a Brand text style so it keeps Formie\'s line height, and no other part', function () {
        $hooks = ['data-fl-node' => 'form.label'];
        $config = FormieParts::themeConfig([
            'label' => ['classes' => 'fl-text-body-sm font-medium', 'attributes' => $hooks],
            'option' => ['classes' => 'md:fl-text-body-md', 'attributes' => []],
            'input' => ['classes' => 'fl-text-body-md px-3', 'attributes' => []],
            'instructions' => ['classes' => 'text-[var(--fl-neutral-600)]', 'attributes' => []],
            'error' => ['classes' => 'fl-text-body-sm', 'attributes' => []],
        ]);

        expect($config['fieldLabel'])->toBe(['class' => 'fl-text-body-sm font-medium fl-plugin-leading'] + $hooks)
            ->and($config['checkboxes']['fieldOptionLabel']['class'])->toBe('md:fl-text-body-md fl-plugin-leading')
            ->and($config['singleLineText']['fieldInput']['class'])->toBe('fl-text-body-md px-3 fl-plugin-leading')
            ->and($config['fieldInstructions']['class'])->toBe('text-[var(--fl-neutral-600)]')
            ->and($config['fieldError'])->toBe(['class' => 'formie-field-error fl-text-body-sm']);
    });

    it('marks the text parts Formie always draws on the server', function () {
        expect(FormieParts::PLUGIN_LEADING)->toBe(['label', 'instructions', 'input', 'textarea', 'select', 'option']);
    });

    it('declares Formie\'s cascade layers as its stylesheets do, in their order', function () {
        $css = (string) file_get_contents(fl_fp_frontend_css('formie-base.css'))
            . (string) file_get_contents(fl_fp_frontend_css('formie-theme.css'));

        expect(LayerOrder::declared($css))->toBe(FormieProvider::LAYERS)
            ->and((new FormieProvider())->cssLayers())->toBe(FormieProvider::LAYERS);
    });

    it('merges the parts\' slots beside the Brand on the form slot', function () {
        $options = FormieProvider::renderOptions(false, ['submit' => ['classes' => 'px-6', 'attributes' => []]]);

        expect(array_keys($options['themeConfig']))->toBe(['form', 'submitButton', 'rowSubmitButton', 'checkboxes', 'radioButtons', 'agree'])
            ->and($options['themeConfig']['submitButton'])->toBe(['class' => 'px-6'])
            ->and($options['themeConfig']['form'])->toHaveKey('cssVars');
    });
});
