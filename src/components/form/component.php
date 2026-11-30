<?php

// Form: a form of the site's forms plugin, chosen per block, with an optional title and description
// (docs/internal/integrations/FORMS-PLUGINS.md §18.5). The forms plugin owns the form: its fields, rows, labels, validation,
// messages and submissions. The block names it by handle (fl_form, fields\FormField) and renders it through the
// plugin's adapter (forms\FormProvider). Without a forms plugin, or for a handle it has no form for, the form node
// renders nothing and the rest of the module stays.
//
// The shipped Stacked and Split presets are class-only differences of one 'default' variant: the title above the
// form, or beside it from lg. The form node is the form fragment (FormFragment): its parts, the plugin's labels, fields,
// options, errors, buttons and messages, are elements a preset styles.
//
// Heading: fl_form_content holds the title (fl_title_field) and the description directly (fl_simple_rich_text), as
// fl_cta_content does, hence the fragment's 'sources'. It has no chip and no subtitle.
//
// Preview: the preset's form sample (Preview content), else the forms plugin's first form, with the Brand on its theme
// (FormView::preview()); without a forms plugin or a form, a neutral form drawing, as a missing sample image previews
// AssetView::neutral(), so the layout keeps its shape.
return [
    'handle' => 'form',
    'name' => 'Form',
    'description' => 'A form chosen from the forms plugin, with a title and a short text.',
    'category' => 'modules',
    'icon' => 'form',
    // The Craft icon the CP's sidebar lists it with.
    'cpIcon' => 'envelope',
    'settingsVersion' => 1,
    'craft' => [
        'entryType' => 'fl_form_module',
        'engine' => 'modules',
        'presetField' => 'fl_form_dropdown',
        'global' => null,
    ],
    // The main heading, whose tag a block may choose (P12, fl_heading_tag).
    'heading' => 'heading.title',
    'props' => [
        'heading' => [
            'use' => 'heading',
            'source' => 'fl_form_content',
            'chip' => false,
            'subtitle' => false,
            'sources' => ['description' => 'fl_simple_rich_text'],
            'placeholders' => [
                'title' => 'Get in touch',
                'description' => 'Tell us about your project and we will get back to you within one working day.',
            ],
        ],
        'form' => [
            'type' => 'form',
            'label' => 'Form',
            'source' => 'fl_form',
            'placeholder' => 'contact',
            'sample' => 'form',
            'node' => 'form',
        ],
    ],
    'samples' => [
        'form' => ['label' => 'Form', 'kind' => 'form'],
    ],
    'variants' => [
        'default' => [
            'label' => 'Form',
            'blocks' => ['before', 'after'],
            'nodes' => [
                [
                    'id' => 'section', 'label' => 'Section', 'tag' => 'div',
                    'children' => [
                        [
                            'id' => 'layout', 'label' => 'Layout', 'tag' => 'div',
                            'children' => [
                                [
                                    'id' => 'content', 'label' => 'Content', 'tag' => 'div',
                                    'children' => [
                                        ['use' => 'heading', 'id' => 'heading', 'label' => 'Titles', 'chip' => false, 'subtitle' => false],
                                    ],
                                ],
                                ['use' => 'form', 'id' => 'form', 'label' => 'Form', 'sample' => 'form'],
                            ],
                        ],
                    ],
                ],
            ],
        ],
    ],
    'editor' => ['previewStates' => [], 'repeat' => null],
];
