<?php

use celo4ever\fieldslibrary\manifest\ComponentDefinition;

require_once dirname(__DIR__) . '/support.php';

// The Form manifest (docs/internal/integrations/FORMS-PLUGINS.md §18.5): a module whose form comes from the site's forms plugin
// by handle, under an optional title and description. The shared checks of every component live in
// AllComponentsTest.php; this file pins the Form decisions.

// Pre:  none
// Post: returns the loaded Form definition
function fl_form(): ComponentDefinition
{
    return fl_mf_library()->get('form');
}

it('identifies the Form module and its Craft wiring', function () {
    $form = fl_form();

    expect([$form->handle(), $form->name(), $form->category(), $form->icon(), $form->settingsVersion()])->toBe(['form', 'Form', 'modules', 'form', 1])
        ->and($form->craft())->toBe(['entryType' => 'fl_form_module', 'engine' => 'modules', 'presetField' => 'fl_form_dropdown', 'global' => null])
        ->and($form->variantNames())->toBe(['default']);
});

it('has its tree: the titles beside or above the form, and the form\'s parts', function () {
    $shape = array_map(
        static fn (array $n): array => [$n['tag'], $n['parent'], $n['hidden'], $n['fragment']],
        array_column(fl_form()->nodes('default'), null, 'id'),
    );

    expect($shape)->toBe([
        'section' => ['div', null, false, null],
        'layout' => ['div', 'section', false, null],
        'content' => ['div', 'layout', false, null],
        'heading' => ['div', 'content', false, 'heading'],
        'heading.title' => ['h2', 'heading', false, 'heading'],
        'heading.description' => ['div', 'heading', false, 'heading'],
        'form' => ['div', 'layout', false, 'form'],
        'form.sample' => ['img', 'form', false, 'form'],
        'form.success' => ['div', 'form', false, 'form'],
        'form.failure' => ['div', 'form', false, 'form'],
        'form.rows' => ['div', 'form', false, 'form'],
        'form.row' => ['div', 'form.rows', false, 'form'],
        'form.field' => ['div', 'form.row', false, 'form'],
        'form.label' => ['label', 'form.field', false, 'form'],
        'form.required' => ['span', 'form.label', false, 'form'],
        'form.instructions' => ['div', 'form.field', false, 'form'],
        'form.input' => ['input', 'form.field', false, 'form'],
        'form.textarea' => ['textarea', 'form.field', false, 'form'],
        'form.select' => ['select', 'form.field', false, 'form'],
        'form.options' => ['div', 'form.field', false, 'form'],
        'form.option' => ['label', 'form.options', false, 'form'],
        'form.error' => ['div', 'form.field', false, 'form'],
        'form.rowButtons' => ['div', 'form.row', false, 'form'],
        'form.buttons' => ['div', 'form', false, 'form'],
        'form.submit' => ['button', 'form.buttons', false, 'form'],
    ]);
});

it('renders every form part on the server, through the forms plugin\'s adapter', function () {
    expect(fl_form()->editor()['serverNodes'])->toBe(array_map(static fn (string $part): string => "form.{$part}", ['sample', 'success', 'failure', 'rows', 'row', 'field', 'label', 'required', 'instructions', 'input', 'textarea', 'select', 'options', 'option', 'error', 'rowButtons', 'buttons', 'submit']));
});

it('reads the form by handle from fl_form and the titles from fl_form_content', function () {
    expect(fl_mf_prop_shape(fl_form()))->toBe([
        'heading.title' => ['richText', 'fl_form_content.fl_title_field.fl_inline_text'],
        'heading.description' => ['richText', 'fl_form_content.fl_simple_rich_text'],
        'form' => ['form', 'fl_form'],
    ]);
});

it('has no chip, no subtitle and no toggle', function () {
    expect(fl_form()->node('default', 'heading.chip'))->toBeNull()
        ->and(fl_form()->node('default', 'heading.subtitle'))->toBeNull()
        ->and(fl_form()->toggles())->toBe([]);
});

it('previews the form its form sample names, which the form node is', function () {
    expect(fl_form()->samples())->toBe(['form' => ['label' => 'Form', 'kind' => 'form']])
        ->and(fl_form()->props()['form']['sample'])->toBe('form')
        ->and(fl_form()->node('default', 'form')['sample'])->toBe('form')
        ->and(fl_form()->node('default', 'form.input')['sample'])->toBeNull();
});

it('rings an option while its control or a link in its text has the keyboard focus, from a new preset on, and no label', function () {
    expect(fl_form()->node('default', 'form.option')['profile'])->toBe('form:option')
        ->and(fl_form()->allowedGroups('default', 'form.option'))->toBe(fl_mf_focusable(['textStyle', 'textSize', 'fontWeight', 'letterSpacing', 'textTransform', 'textColor']))
        ->and(fl_form()->initialSettings('default')['nodes']['form.option'] ?? null)->toBe(['style' => fl_mf_ring('outside', 'optionFocus')])
        ->and(fl_form()->allowedGroups('default', 'form.label'))->not->toContain('outlineStyle');
});

it('previews its placeholders, the form by a handle the preview never renders', function () {
    expect(fl_mf_placeholders(fl_form()))->toBe([
        'heading.title' => 'Get in touch',
        'heading.description' => 'Tell us about your project and we will get back to you within one working day.',
        'form' => 'contact',
    ]);
});
