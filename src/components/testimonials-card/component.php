<?php

// Testimonials card: the look of one testimonial. It has no entry type of its own: the testimonials
// component renders one card per entry of its fl_testimonials field, with the card preset its 'card' ref
// (or the entry's fl_testimonials_card override) picks.
//
// Category 'styles': like button-style and link-style, a card preset is a look that another component's
// preset references, never a block an editor places.
//
// Props: sources are relative to the fl_testimonial entry being rendered. 'items' only feeds the CP
// preview (one card per placeholder, repeated per editor.repeat). The company is the fl_company field
// (docs/specs/P2-CONTRACTS.md §6.4, K2).
//
// Samples: the site renders each testimonial's own fl_image, so 'avatar' stands in for it in the CP
// preview. The dark variant has no avatar node.
//
// Template structure, not modelled: the dark name's literal "— " prefix, the light card's star svgs (one
// per point, inside the 'stars' row, which colours them) and the gradient quote icon and unclassed wrappers.
return [
    'handle' => 'testimonials-card',
    'name' => 'Testimonials card',
    'description' => 'The look of a testimonial\'s card, shared by the testimonials that use it.',
    'category' => 'styles',
    'icon' => 'testimonials-card',
    // The Craft icon the CP's sidebar lists it with.
    'cpIcon' => 'id-card',
    'settingsVersion' => 1,
    'craft' => [
        'entryType' => null,
        'engine' => null,
        'presetField' => 'fl_testimonials_card',
        'global' => null,
    ],
    'props' => [
        'items' => [
            'type' => 'blocks',
            'label' => 'Testimonials',
            'source' => null,
            'placeholder' => [
                ['name' => 'Sarah K.', 'role' => 'Product Designer', 'text' => 'Absolutely love the clean design and attention to detail. Made our onboarding 10x easier.', 'stars' => 5, 'company' => 'Northpeak'],
                ['name' => 'James L.', 'role' => 'Engineering Lead', 'text' => 'The API is incredibly well documented. Saved us weeks of integration time.', 'stars' => 4, 'company' => 'Fieldnote'],
                ['name' => 'Maria T.', 'role' => 'CEO', 'text' => 'This has become our go-to solution. The team is responsive and the product keeps getting better.', 'stars' => 5, 'company' => 'Oakline Studio'],
            ],
        ],
        'items.text' => [
            'type' => 'richText',
            'label' => 'Text',
            'source' => 'fl_simple_rich_text',
            'placeholder' => 'Absolutely love the clean design and attention to detail. Made our onboarding 10x easier.',
        ],
        'items.name' => [
            'type' => 'text',
            'label' => 'Name',
            'source' => 'fl_name',
            'placeholder' => 'Sarah K.',
        ],
        'items.role' => [
            'type' => 'text',
            'label' => 'Role',
            'source' => 'fl_role',
            'placeholder' => 'Product Designer',
        ],
        'items.stars' => [
            'type' => 'custom',
            'label' => 'Star rating',
            'source' => 'fl_star_rating',
            'placeholder' => 5,
        ],
        'items.avatar' => [
            'type' => 'asset',
            'label' => 'Avatar',
            'source' => 'fl_image',
            'sample' => 'avatar',
        ],
        'items.company' => [
            'type' => 'text',
            'label' => 'Company',
            'source' => 'fl_company',
            'placeholder' => 'Northpeak',
        ],
    ],
    'samples' => [
        'avatar' => ['label' => 'Avatar'],
    ],
    'variants' => [
        'dark' => [
            'label' => 'Dark',
            'nodes' => [
                [
                    'id' => 'card', 'label' => 'Card wrapper', 'tag' => 'div',
                    'children' => [
                        ['id' => 'role', 'label' => 'Role', 'tag' => 'p'],
                        ['id' => 'text', 'label' => 'Card text', 'tag' => 'div'],
                        ['id' => 'name', 'label' => 'Card name', 'tag' => 'p'],
                    ],
                ],
            ],
        ],
        'light' => [
            'label' => 'Light',
            'nodes' => [
                [
                    'id' => 'card', 'label' => 'Card wrapper', 'tag' => 'div',
                    'children' => [
                        [
                            'id' => 'stars', 'label' => 'Stars', 'tag' => 'div', 'initial' => ['style' => ['containerDisplay' => 'flex', 'gap' => '1']],
                            'children' => [
                                // One star per point of the rating, drawn in currentColor.
                                ['id' => 'star', 'label' => 'Star', 'tag' => 'svg', 'controls' => ['imageWidth', 'imageHeight', 'textColor', 'opacity'], 'initial' => ['style' => ['imageWidth' => '3.5', 'imageHeight' => '3.5']]],
                            ],
                        ],
                        ['id' => 'text', 'label' => 'Card text', 'tag' => 'div'],
                        [
                            'id' => 'authorRow', 'label' => 'Author row', 'tag' => 'div',
                            'children' => [
                                ['use' => 'image', 'id' => 'avatar', 'label' => 'Avatar', 'sample' => 'avatar'],
                                ['id' => 'name', 'label' => 'Card name', 'tag' => 'p'],
                            ],
                        ],
                    ],
                ],
            ],
        ],
        'gradient' => [
            'label' => 'Gradient',
            'nodes' => [
                [
                    'id' => 'card', 'label' => 'Card wrapper', 'tag' => 'div',
                    'children' => [
                        [
                            'id' => 'quote', 'label' => 'Quote mark', 'tag' => 'div',
                            'children' => [
                                ['id' => 'quoteIcon', 'label' => 'Quote icon', 'tag' => 'svg', 'controls' => ['imageWidth', 'imageHeight', 'opacity'], 'initial' => ['style' => ['imageWidth' => '20px', 'imageHeight' => '18px', 'svgFill' => 'white', 'opacity' => '70']]],
                            ],
                        ],
                        ['id' => 'text', 'label' => 'Card text', 'tag' => 'div'],
                        [
                            'id' => 'authorRow', 'label' => 'Author row', 'tag' => 'div',
                            'children' => [
                                ['use' => 'image', 'id' => 'avatar', 'label' => 'Avatar', 'sample' => 'avatar'],
                                [
                                    'id' => 'author', 'label' => 'Author', 'tag' => 'div',
                                    'children' => [
                                        ['id' => 'name', 'label' => 'Card name', 'tag' => 'p'],
                                        ['id' => 'company', 'label' => 'Company', 'tag' => 'p'],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ],
    ],
    'editor' => ['previewStates' => [], 'repeat' => ['prop' => 'items', 'default' => 3, 'min' => 1, 'max' => 6]],
];
