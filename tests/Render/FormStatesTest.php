<?php

use celo4ever\fieldslibrary\controls\Compiler;
use celo4ever\fieldslibrary\manifest\ManifestLoader;
use celo4ever\fieldslibrary\manifest\SettingsValidator;
use celo4ever\fieldslibrary\tests\Render\Support\ArrayFormProvider;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;

require_once __DIR__ . '/support.php';
require_once dirname(__DIR__) . '/Manifest/support.php';

// The form states (docs/integrations/FORMS-PRESET-LOOK.md): a control's focus, error and disabled looks, through the
// browser's own marks a forms plugin keeps, and the field states of the parts inside a form field, which takes
// system.fieldGroup. Each is for the nodes that can take it, as the validator holds.

// Pre:  $nodes are the Form · Stacked preset's node settings to add
// Post: returns the paths the validator refuses in them
function fl_fs_refused(array $nodes): array
{
    $h = RenderHarness::make();
    $settings = $h->presets->byHandle('form', 'stacked')->settings;
    $settings['nodes'] = $nodes + $settings['nodes'];

    return array_column(SettingsValidator::validate(RenderHarness::library()->get('form'), 'default', $settings, RenderHarness::registry())->errors(), 'path');
}

describe('form states', function () {
    it('compiles each with the browser\'s own mark, per breakpoint, after the other states', function () {
        $classes = (new Compiler(RenderHarness::registry()))->compileNode(['style' => ['borderColor' => ['base' => 'neutral-300', 'hover' => 'neutral-400', 'focus' => 'primary-500', 'md:invalid' => 'neutral-900', 'disabled' => 'neutral-200']]]);

        expect(Compiler::splitTokens($classes))->toBe([
            'border-[var(--fl-neutral-300)]', 'hover:border-[var(--fl-neutral-400)]', 'focus-visible:border-[var(--fl-primary-500)]',
            'disabled:border-[var(--fl-neutral-200)]', 'md:aria-[invalid=true]:border-[var(--fl-neutral-900)]',
        ]);
    });

    it('lets a control use its own states, a button or link its focus and disabled, and no other element', function () {
        expect(fl_fs_refused(['form.input' => ['style' => ['borderColor' => ['focus' => 'primary-500', 'invalid' => 'neutral-900', 'disabled' => 'neutral-200']]]]))->toBe([])
            ->and(fl_fs_refused(['heading.title' => ['style' => ['textColor' => ['focus' => 'primary-500']]]]))->toBe(['nodes.heading.title.style.textColor.focus'])
            ->and(fl_fs_refused(['form.label' => ['style' => ['textColor' => ['invalid' => 'neutral-900']]]]))->toBe(['nodes.form.label.style.textColor.invalid']);
    });

    it('lets an option take its control\'s focus, and no other part', function () {
        expect(fl_fs_refused(['form.option' => ['style' => ['outlineStyle' => ['optionFocus' => 'solid'], 'outlineColor' => ['optionFocus' => 'ink-accent']]]]))->toBe([])
            ->and(fl_fs_refused(['form.label' => ['style' => ['textColor' => ['optionFocus' => 'primary-500']]]]))->toBe(['nodes.form.label.style.textColor.optionFocus'])
            ->and(fl_fs_refused(['form.input' => ['style' => ['outlineColor' => ['optionFocus' => 'ink-accent']]]]))->toBe(['nodes.form.input.style.outlineColor.optionFocus']);
    });

    it('lets a part inside a form field follow the field, and no element outside one', function () {
        expect(fl_fs_refused(['form.label' => ['style' => ['textColor' => ['fieldFocus' => 'primary-500', 'fieldInvalid' => 'neutral-900']]]]))->toBe([])
            ->and(fl_fs_refused(['form.rows' => ['style' => ['gapY' => 'md']], 'form.success' => ['style' => ['textColor' => ['fieldInvalid' => 'neutral-900']]]]))->toBe(['nodes.form.success.style.textColor.fieldInvalid']);
    });

    it('gives the form field its group while a part inside it follows the field, and hands the plugin the parts\' classes', function () {
        $forms = new ArrayFormProvider();
        $h = RenderHarness::make(['forms' => $forms]);
        $settings = fl_form_bare($h->presets->byHandle('form', 'stacked')->settings);
        $settings['nodes']['form.label'] = ['style' => ['textColor' => ['fieldInvalid' => 'neutral-900']]];
        $settings['nodes']['form.input'] = ['style' => ['borderColor' => ['focus' => 'primary-500']]];
        $h->engine->renderPreset('form', null, ['mode' => 'site', 'source' => fl_form_block(), 'variant' => 'default', 'settings' => $settings]);

        expect($forms->parts[0])->toBe([
            'field' => ['classes' => 'group/field', 'attributes' => []],
            'label' => ['classes' => 'group-has-[[aria-invalid=true]]/field:text-[var(--fl-neutral-900)]', 'attributes' => []],
            'input' => ['classes' => 'focus-visible:border-[var(--fl-primary-500)]', 'attributes' => []],
        ]);
    });

    it('turns the form\'s errors on while its error look is edited, and checks a preview state\'s edit states', function () {
        $invalid = RenderHarness::library()->get('form')->editor()['previewStates'][0];
        $refused = fn () => (new ManifestLoader())->fromArray(fl_mf_manifest(['editor' => ['previewStates' => [['key' => 'open', 'label' => 'Open', 'states' => ['nope']]]]]), RenderHarness::registry());

        expect($invalid['states'])->toBe(['invalid', 'fieldInvalid'])
            ->and(fl_mf_error_keys($refused))->toBe(['editor.previewStates[0].states[0] invalid_value']);
    });
});

describe('form groups', function () {
    it('gives a control its placeholder and caret colours, and the text area alone its resize handle', function () {
        $form = RenderHarness::library()->get('form');
        $groups = static fn (string $id): array => $form->allowedGroups('default', $id) ?? [];

        expect($groups('form.input'))->toContain('placeholderColor', 'caretColor')
            ->and($groups('form.input'))->not->toContain('resize')
            ->and($groups('form.textarea'))->toContain('placeholderColor', 'caretColor', 'resize')
            ->and(RenderHarness::registry()->group('placeholderColor')['states'])->toBe(['focus', 'fieldFocus', 'invalid', 'fieldInvalid', 'disabled']);
    });

    it('compiles the placeholder colour, in the form states too, the caret colour and the resize handle', function () {
        $classes = (new Compiler(RenderHarness::registry()))->compileNode(['style' => [
            'placeholderColor' => ['base' => 'neutral-400', 'focus' => 'neutral-300'],
            'caretColor' => 'primary-500',
            'resize' => 'vertical',
        ]]);

        expect(Compiler::splitTokens($classes))->toBe(['placeholder-[var(--fl-neutral-400)]', 'focus-visible:placeholder-[var(--fl-neutral-300)]', 'caret-[var(--fl-primary-500)]', 'resize-y']);
    });
});
