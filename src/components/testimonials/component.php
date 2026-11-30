<?php

// Testimonials: an optional heading over the entry's testimonials, each rendered with a
// testimonials-card preset, from the block's content fields.
//
// Variants: grid, scroll and vertical. Scroll renders the list twice in a forward track and the reversed
// list twice in a reverse track, each inside a row wrapper; both wrappers share their classes, so
// 'rowWrapper' is one node rendered per row (S10.1). Vertical splits the list into three columns of
// ceil(n/3), each rendered twice.
//
// Card style: the preset's 'card' ref picks the default testimonials-card preset; the entry's
// fl_testimonials_card field overrides it ('card' prop). With neither set, the cards render with the
// default card (N14).
//
// The entry type's Style tab also lists field uids e4e6e53f-c316-422f-97af-b00bf14923f9 and
// 7895d254-c92c-4919-a103-80c1a1e7a7ef, which have no field in project config and no template reads;
// they are not props (docs/specs/P2-CONTRACTS.md §6.5).
//
// Items: the cards render each fl_testimonial entry's fields (see testimonials-card), so the list
// placeholder is the card's own sample data, which the CP preview repeats (editor.repeat). 'items.avatar' declares the card's
// avatar field on the list so the site query eager-loads it for every item (N21); this template does not
// read it, and its empty placeholder leaves the preview to the card's own avatar sample.
//
// The tracks and columns move with their presets' marquees (Effects › Animation, with each one's Loop duration and
// Direction, 2.25.0), so they are not modelled here. Scroll and vertical move on their own, so each has a pause control,
// the marqueeControl fragment's 'marquee.pause' (resources/runtime/HOOKS.md §14, WCAG 2.2.2): in the second row of
// scroll, among the columns of vertical.
return [
    'handle' => 'testimonials',
    'name' => 'Testimonials',
    'description' => 'Quotes from customers, each with a name, a role and a photo, in a card style.',
    'category' => 'modules',
    'icon' => 'testimonials',
    // The Craft icon the CP's sidebar lists it with.
    'cpIcon' => 'quote-left',
    'settingsVersion' => 1,
    'craft' => [
        'entryType' => 'fl_testimonials_module',
        'engine' => 'modules',
        'presetField' => 'fl_testimonials_layout',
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
                'title' => 'What our customers say',
                'subtitle' => 'Loved by teams worldwide',
                'description' => 'A short description introducing this set of testimonials.',
            ],
        ],
        'items' => [
            'type' => 'blocks',
            'label' => 'Testimonials',
            'source' => 'fl_testimonials',
            'placeholder' => [
                ['name' => 'Sarah K.', 'role' => 'Product Designer', 'text' => 'Absolutely love the clean design and attention to detail. Made our onboarding 10x easier.', 'stars' => 5, 'company' => 'Northpeak'],
                ['name' => 'James L.', 'role' => 'Engineering Lead', 'text' => 'The API is incredibly well documented. Saved us weeks of integration time.', 'stars' => 4, 'company' => 'Fieldnote'],
                ['name' => 'Maria T.', 'role' => 'CEO', 'text' => 'This has become our go-to solution. The team is responsive and the product keeps getting better.', 'stars' => 5, 'company' => 'Oakline Studio'],
            ],
            'node' => ['container', 'track', 'trackReverse', 'col1', 'col2', 'col3'],
        ],
        'items.avatar' => [
            'type' => 'asset',
            'label' => 'Avatar',
            'source' => 'fl_image',
            'placeholder' => '',
        ],
        // The empty value of the card-style dropdown: no override, so the preview shows the preset's own card.
        'card' => [
            'type' => 'custom',
            'label' => 'Card style override',
            'source' => 'fl_testimonials_card',
            'placeholder' => '',
        ],
    ],
    'refs' => [
        'card' => [
            'label' => 'Card style', 'component' => 'testimonials-card', 'overridableBy' => 'card',
            'node' => ['section', 'container', 'track', 'trackReverse', 'grid', 'col1', 'col2', 'col3'],
        ],
    ],
    'variants' => [
        'grid' => [
            'label' => 'Grid',
            'blocks' => ['before', 'after', 'item'],
            'nodes' => [
                [
                    'id' => 'section', 'label' => 'Section', 'tag' => 'div',
                    'children' => [
                        ['use' => 'heading', 'id' => 'heading'],
                        ['id' => 'container', 'label' => 'Grid container', 'tag' => 'div'],
                    ],
                ],
            ],
        ],
        'scroll' => [
            'label' => 'Scroll',
            'blocks' => ['before', 'after'],
            'nodes' => [
                [
                    'id' => 'section', 'label' => 'Section', 'tag' => 'div', 'initial' => ['style' => ['overflow' => 'hidden']],
                    'children' => [
                        ['use' => 'heading', 'id' => 'heading'],
                        [
                            'id' => 'rowWrapper', 'label' => 'Row wrapper', 'tag' => 'div', 'initial' => ['style' => ['position' => 'relative', 'overflow' => 'hidden']],
                            'children' => [
                                [
                                    'id' => 'track', 'label' => 'Track (forward)', 'tag' => 'div',
                                    'children' => [
                                        // Each card's slot in both tracks, which sizes it in the row.
                                        ['id' => 'cardSlot', 'label' => 'Card slot', 'tag' => 'div', 'initial' => ['style' => ['imageWidth' => '80', 'flexShrink' => 'shrink-0']]],
                                    ],
                                ],
                                ['use' => 'marqueeControl', 'id' => 'marquee', 'place' => ['right' => '2', 'bottom' => '2']],
                                ['id' => 'trackReverse', 'label' => 'Track (reverse)', 'tag' => 'div'],
                            ],
                        ],
                    ],
                ],
            ],
        ],
        'vertical' => [
            'label' => 'Vertical columns',
            'blocks' => ['before', 'after', 'item'],
            'nodes' => [
                [
                    'id' => 'section', 'label' => 'Section', 'tag' => 'div', 'initial' => ['style' => ['overflow' => 'hidden', 'position' => 'relative']],
                    'children' => [
                        ['use' => 'heading', 'id' => 'heading'],
                        [
                            'id' => 'grid', 'label' => 'Grid', 'tag' => 'div', 'initial' => ['style' => ['position' => 'relative', 'overflow' => 'hidden']],
                            'children' => [
                                ['use' => 'marqueeControl', 'id' => 'marquee', 'place' => ['right' => '2', 'bottom' => '2']],
                                ['id' => 'col1', 'label' => 'Column 1', 'tag' => 'div'],
                                ['id' => 'col2', 'label' => 'Column 2', 'tag' => 'div'],
                                ['id' => 'col3', 'label' => 'Column 3', 'tag' => 'div'],
                            ],
                        ],
                    ],
                ],
            ],
        ],
    ],
    'editor' => ['previewStates' => [], 'repeat' => ['prop' => 'items', 'default' => 6, 'min' => 1, 'max' => 12]],
];
