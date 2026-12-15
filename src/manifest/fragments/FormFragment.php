<?php

namespace celo4ever\fieldslibrary\manifest\fragments;

use celo4ever\fieldslibrary\manifest\Fragment;

// A form of the site's forms plugin and its parts (docs/integrations/FORMS-PRESET-LOOK.md): the Form module's form
// and the «Form» an import gains after it (FORMIE-WITH-FIELDS-LIBRARY.md §2). The node '<id>' is the template's
// wrapper; every part (forms\FormProvider::PARTS) is an element '<id>.<part>' a preset styles like any other, which the
// forms plugin's markup takes through its adapter. A part has no element of the template's own, so its markup depends
// on its compiled classes: a style change takes a server render (editor.serverNodes).
//
// The preview shows the form as the forms plugin draws it: the form its 'sample' names, a form sample of the component
// (the plugin's first form until a preset picks one). Its preview states show it with its errors ('<id>Invalid', on
// while a field error or the error message is selected, or an error look edited) or with its success message
// ('<id>Sent'). The field part is a form field (the node key 'field'): its parts may follow its focus and its errors
// (Registry::FIELD_STATES).
//
// The tree reads as a form: its messages, the rows of fields (a field's label, required mark, instructions, controls,
// options and error, and the buttons when they end the last row), and the buttons below the rows. A part's profile offers what that part can take: the layout parts their gaps,
// the texts their type, the controls a box, and the submit a button style of the site's (styleRef), Formie's own button
// until a preset picks one.
/** @internal */
final class FormFragment implements Fragment
{
    // The form theme's groups (controls/groups/form.php), which the wrapper takes beside its own.
    private const THEME = [
        '+formAccent', '+formAccentHover', '+formEdge', '+formFocus', '+formHeading', '+formText', '+formMuted', '+formLink',
        '+formLinkHover', '+formButtonText', '+formRadius', '+formTextStyle',
    ];

    // Pre:  none
    // Post: returns 'form'
    public static function name(): string
    {
        return 'form';
    }

    // Pre:  none
    // Post: returns the parameter defaults
    public static function params(): array
    {
        return [
            'label' => 'Form',          // editor label of the wrapper
            'sample' => null,           // the component's form sample the CP preview shows in it
        ];
    }

    // Pre:  as Fragment::expand()
    // Post: as Fragment::expand(): the wrapper '$id' holding the part tree, no toggles, no props, every part a server
    //       node, and the preview states '<id>Invalid' and '<id>Sent'
    public static function expand(string $id, array $params): array
    {
        $node = static fn (string $part, string $label, string $tag, string $profile, array $more = []): array => ['id' => "{$id}.{$part}", 'label' => $label, 'tag' => $tag, 'profile' => $profile] + $more;
        $field = $node('field', 'Field', 'div', 'form:layout', ['field' => true, 'children' => [
            $node('label', 'Label', 'label', 'form:text', ['children' => [
                $node('required', 'Required mark', 'span', 'form:text', ['controls' => ['textColor', 'fontWeight']]),
            ]]),
            $node('instructions', 'Instructions', 'div', 'form:text'),
            $node('input', 'Text field', 'input', 'form:control', ['initial' => ['focusRing' => 'outside']]),
            $node('textarea', 'Text area', 'textarea', 'form:control', ['controls' => ['+resize'], 'initial' => ['focusRing' => 'outside']]),
            $node('select', 'Select', 'select', 'form:control', ['initial' => ['focusRing' => 'outside']]),
            // The forms plugin draws a choice's box at the top of its label, so the label takes no line height; it may
            // hide the choice's own control, so the option draws its focus ring (Option focus).
            $node('options', 'Options', 'div', 'form:layout', ['children' => [
                $node('option', 'Option', 'label', 'form:option', ['controls' => ['-lineHeight'], 'initial' => ['focusRing' => 'outside']]),
            ]]),
            $node('error', 'Field error', 'div', 'form:text'),
        ]]);
        $parts = [
            // The neutral sample the preview shows without a form of the forms plugin: a drawing that fills the box.
            $node('sample', 'Sample drawing', 'img', 'tag:img', ['controls' => ['+containerDisplay'], 'initial' => ['style' => ['containerDisplay' => 'block', 'imageHeight' => 'auto', 'imageWidth' => 'full']]]),
            $node('success', 'Success message', 'div', 'form:box'),
            $node('failure', 'Error message', 'div', 'form:box'),
            $node('rows', 'Rows', 'div', 'form:layout', ['children' => [
                $node('row', 'Row', 'div', 'form:layout', ['children' => [
                    $field,
                    $node('rowButtons', 'Row buttons', 'div', 'form:buttons'),
                ]]),
            ]]),
            $node('buttons', 'Buttons', 'div', 'form:buttons', ['children' => [
                $node('submit', 'Submit', 'button', 'button', ['styleRef' => ['button-style'], 'defaultStyle' => false, 'initial' => ['focusRing' => 'outside']]),
            ]]),
        ];

        return [
            // The wrapper holds the form's theme (controls/groups/form.php): what the forms plugin draws its own
            // controls with, inherited by every part.
            'nodes' => [['id' => $id, 'label' => $params['label'], 'tag' => 'div', 'sample' => FragmentParams::name($params['sample'], 'sample'), 'controls' => self::THEME, 'children' => $parts]],
            'toggles' => [],
            'props' => [],
            'serverNodes' => self::ids($parts),
            'previewStates' => [
                ['key' => "{$id}Invalid", 'label' => 'Form errors', 'reveals' => ["{$id}.error", "{$id}.failure"], 'states' => ['invalid', 'fieldInvalid']],
                ['key' => "{$id}Sent", 'label' => 'Form sent', 'reveals' => ["{$id}.success"]],
            ],
        ];
    }

    // Pre:  $nodes are node specs
    // Post: returns their ids and their descendants', in tree order
    private static function ids(array $nodes): array
    {
        $ids = [];
        foreach ($nodes as $node) {
            array_push($ids, $node['id'], ...self::ids($node['children'] ?? []));
        }

        return $ids;
    }
}
