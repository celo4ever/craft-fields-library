<?php

// FAQs: an optional heading over an accordion of questions, from the block's content fields.
//
// Variants: columns (one list) and two-columns (the items split into two columns of ceil(n/2)). In
// two-columns the column nodes (col, card, …) are rendered once per column, so both columns share their
// classes (S10.1).
//
// Background images: every node with the 'background' flag takes bg.image / bg.hover, the heading
// wrapper 'heading' included; the template renders each pair on its node.
//
// The question is a <button> with the registry 'link' profile and no style select, inside its heading
// 'questionHeading' (an <h3> whose level a preset may choose, P12: it holds only the button, a phrasing
// element). Its text and its plus/minus icon (templates/_icon.twig) are nodes; the panel's aria attributes and the
// accordion hooks (HOOKS.md §2) are template structure.
// P15 (docs/specs/P15-EVERY-VALUE.md): every element the templates draw is a node and every value it renders is the
// preset's. The runtime marks state (resources/runtime/HOOKS.md §2): the question's aria-expanded (Open), which the
// icon's vertical bar follows to turn the plus into a minus, and the answer panel's data-fl-open, without which it takes
// its Closed look: one grid row of 0fr, which its transition grows to 1fr, its content's height, as it opens. The reveal
// inside it holds no margin, so the row closes to nothing whatever spacing the answer has.
$question = [
    'id' => 'questionHeading', 'label' => 'Question heading', 'tag' => 'h3',
    'children' => [
        [
            'id' => 'question', 'label' => 'Question button', 'tag' => 'button', 'profile' => 'link',
            'initial' => ['focusRing' => 'outside'],
            'children' => [
                ['id' => 'questionText', 'label' => 'Question text', 'tag' => 'span', 'initial' => ['style' => ['marginRight' => '4']]],
                [
                    'id' => 'questionIcon', 'label' => 'Icon', 'tag' => 'svg',
                    'controls' => ['imageWidth', 'imageHeight', 'textColor', 'opacity', 'marginLeft', 'flexShrink', 'rotate', 'transition', 'transitionDuration', 'transitionEase', 'transitionDelay'],
                    'initial' => ['style' => ['imageWidth' => '3.5', 'imageHeight' => '3.5', 'svgFill' => 'current', 'marginLeft' => 'auto', 'flexShrink' => 'shrink-0']],
                    'children' => [
                        [
                            'id' => 'questionIconBar', 'label' => 'Icon vertical bar', 'tag' => 'path',
                            'controls' => ['containerDisplay', 'opacity', 'rotate', 'transition', 'transitionDuration', 'transitionEase', 'transitionDelay'],
                            'initial' => ['style' => ['containerDisplay' => ['inExpanded' => 'none']]],
                        ],
                    ],
                ],
            ],
        ],
    ],
];

$answer = [
    'id' => 'answerWrap', 'label' => 'Answer panel', 'tag' => 'div', 'background' => true,
    'initial' => ['style' => ['containerDisplay' => 'grid', 'gridRows' => ['base' => '1fr', 'closed' => '0fr'], 'overflow' => 'hidden', 'cssVisibility' => ['closed' => 'invisible']]],
    'children' => [
        [
            'id' => 'answerClip', 'label' => 'Answer reveal', 'tag' => 'div',
            'initial' => ['style' => ['minHeight' => '0', 'overflow' => 'hidden']],
            'children' => [
                [
                    'id' => 'answerInner', 'label' => 'Answer inner', 'tag' => 'div', 'background' => true,
                    'children' => [
                        ['id' => 'answer', 'label' => 'Answer text', 'tag' => 'div', 'background' => true],
                    ],
                ],
            ],
        ],
    ],
];

return [
    'handle' => 'faqs',
    'name' => 'FAQs',
    'description' => 'Questions and their answers, open all at once or one at a time.',
    'category' => 'modules',
    'icon' => 'faqs',
    // The Craft icon the CP's sidebar lists it with.
    'cpIcon' => 'circle-question',
    'settingsVersion' => 1,
    'craft' => [
        'entryType' => 'fl_faqs_module',
        'engine' => 'modules',
        'presetField' => 'fl_faqs_dropdown',
        'global' => null,
    ],
    // The main heading, whose tag a block may choose (P12, fl_heading_tag).
    'heading' => 'heading.title',
    'props' => [
        'heading' => [
            'use' => 'heading',
            'source' => 'fl_section_titles',
            'placeholders' => [
                'chip' => 'New',
                'title' => 'Frequently asked questions',
                'subtitle' => "We've got answers",
                'description' => 'A short description introducing this set of FAQs.',
            ],
        ],
        'items' => [
            'type' => 'blocks',
            'label' => 'FAQs',
            'source' => 'fl_faqs',
            'placeholder' => [
                ['question' => 'How long does it take to set up?', 'answer' => 'Most teams are ready in an afternoon: create the account, invite your colleagues and bring in your first project.'],
                ['question' => 'Which files can I import?', 'answer' => 'Spreadsheets, CSV and JSON files up to 50 MB, from your computer or a shared link.'],
                ['question' => 'Who sees what I publish?', 'answer' => 'Only the people you invite, until you choose to make a page public.'],
                ['question' => 'Where can I ask for help?', 'answer' => 'Write to us from any page of your account, and a person replies within one working day.'],
            ],
            'node' => ['item', 'card'],
        ],
        // Sub-props (P3-CONTRACTS §3.3): sources relative to one fl_faqs block. The preview reads each item
        // from the 'items' placeholder objects; the own placeholders are the first object's values.
        'items.question' => [
            'type' => 'text',
            'label' => 'Question',
            'source' => 'fl_simpleLabel',
            'placeholder' => 'How long does it take to set up?',
        ],
        'items.answer' => [
            'type' => 'richText',
            'label' => 'Answer',
            'source' => 'fl_simple_rich_text',
            'placeholder' => 'Most teams are ready in an afternoon: create the account, invite your colleagues and bring in your first project.',
        ],
    ],
    'variants' => [
        'columns' => [
            'label' => 'Columns',
            'blocks' => ['before', 'after', 'item'],
            'nodes' => [
                [
                    'id' => 'section', 'label' => 'Section', 'tag' => 'div', 'background' => true,
                    'children' => [
                        ['use' => 'heading', 'id' => 'heading', 'background' => true],
                        [
                            'id' => 'list', 'label' => 'List', 'tag' => 'div', 'background' => true,
                            'children' => [
                                [
                                    'id' => 'item', 'label' => 'FAQ item', 'tag' => 'div', 'background' => true,
                                    'children' => [
                                        $question,
                                        $answer,
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ],
        'two-columns' => [
            'label' => 'Two columns',
            'blocks' => ['before', 'after', 'item'],
            'nodes' => [
                [
                    'id' => 'section', 'label' => 'Section', 'tag' => 'div', 'background' => true,
                    'children' => [
                        ['use' => 'heading', 'id' => 'heading', 'background' => true],
                        [
                            'id' => 'wrapper', 'label' => 'FAQs wrapper', 'tag' => 'div', 'background' => true,
                            'children' => [
                                [
                                    'id' => 'grid', 'label' => 'Grid', 'tag' => 'div', 'background' => true,
                                    'children' => [
                                        [
                                            'id' => 'col', 'label' => 'Column', 'tag' => 'div', 'background' => true,
                                            'children' => [
                                                [
                                                    'id' => 'card', 'label' => 'FAQ card', 'tag' => 'div', 'background' => true,
                                                    'children' => [
                                                        $question,
                                                        $answer,
                                                    ],
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ],
    ],
    'editor' => [
        // Selecting an answer's element opens every answer, so the editor shows what it edits (P7).
        'previewStates' => [['key' => 'answersOpen', 'label' => 'Answers open', 'reveals' => ['answerWrap']]],
        'repeat' => null,
        'states' => [
            'expanded' => ['question'],
            'inExpanded' => ['questionText', 'questionIcon', 'questionIconBar'],
            'closed' => ['answerWrap'],
            'starting' => ['answerWrap'],
        ],
    ],
];
