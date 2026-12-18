<?php

// Entries: an optional section heading above a grid of entry cards, with an optional link row below.
// Each variant (cards / portfolio / featured) has its own node tree. Portfolio has no item description;
// featured renders the first entry as a large featured card above the grid of the rest, plus a section
// CTA. Placeholders and the repeat config are those of the default variant (cards).
//
// Items: fl_entries_manual when fl_entries_mode is on, else fl_entries_limit (falling back to 6) entries
// of the fl_entries_source section; the named 'entries' resolver (P3) owns that rule. The 'items.*' props
// are what the templates read from one entry (P3-CONTRACTS §3.3): the element's title, url, postDate and
// section name, and its fl_image, fl_excerpt and fl_category fields. The preview list is keyed by sub-prop
// name, the post date as 'date'. The image and URL take one fixed value; category and section name, which
// only the portfolio meta reads, take one value for every item.
//
// The block's link (sectionCta): its fl_link, the shared Link field (P2-CONTRACTS §6.4, K3), which the link
// row of cards and portfolio and the section CTA of featured render as a button with the link's label;
// neither renders without the link. No endpoint serves more entries, so the row links on instead of loading
// more; its node ids (loadMoreRow, loadMore) stay those the stored presets style. Featured has only the
// section CTA (plugin schema 2.6.0 dropped its link row, which showed the same link). The section CTA's button
// has no default style: its look is its own node values (a pill), or the style preset it references.
//
// Visibility (P8): a new preset starts with the link row and the section CTA hidden. The row is the
// centred div around its button, so hiding it leaves no empty margin; its margin and alignment are the
// preset's.
//
// No samples: item images come from the entries themselves.
//
// A card linked as a whole (docs/specs/CARD-LINK.md): each card's last child is its Card link, an empty link to the
// entry over the whole card, named by the card's title, so the card is one link and its texts stay texts. A new preset
// starts with it hidden, laid over the card (absolute, inset 0, its corners inherited from the card's) with the two-tone
// ring inside its edge: the card clips with Overflow hidden, which would cut a ring outside, and the edge runs over the
// picture. The card is positioned, so the link covers it alone; the templates draw the link only then
// (NodeClasses::covers()).
//
// Node ids are camelCase (loadMore); the heading parts live under the 'heading' fragment
// ('heading.title', …), whose chip is a span: the site renders it so. The item excerpt's node is
// 'description'.
$cardLink = static fn (string $id, string $label): array => [
    'id' => $id, 'label' => $label, 'tag' => 'a', 'profile' => 'card:link', 'hidden' => true,
    'initial' => ['style' => ['position' => 'absolute', 'insetAll' => '0', 'borderRadius' => 'inherit'], 'focusRing' => 'media-inside'],
];

return [
    'handle' => 'entries',
    'name' => 'Entries',
    'description' => 'The latest entries of a section, such as blog posts, each with its image, date and title.',
    'category' => 'modules',
    'icon' => 'entries',
    // The Craft icon the CP's sidebar lists it with.
    'cpIcon' => 'list',
    'settingsVersion' => 1,
    'craft' => [
        'entryType' => 'fl_entries_module',
        'engine' => 'modules',
        'presetField' => 'fl_entries_style',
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
                'title' => 'Latest from the blog',
                'subtitle' => 'Insights and updates',
                'description' => 'A short description introducing this set of entries.',
            ],
        ],
        'items' => [
            'type' => 'entries',
            'label' => 'Entries',
            'source' => 'fl_entries_source',
            'resolver' => 'entries',
            'placeholder' => [
                ['title' => 'How we built our design system from scratch', 'description' => 'A deep dive into the decisions behind our component library and the lessons learned along the way.', 'date' => '2026-06-10', 'image' => ['picture' => 1, 'alt' => 'Entry image']],
                ['title' => 'The future of headless CMS in 2026', 'description' => 'Content architecture is evolving fast. Here\'s what every developer building with modern stacks needs to know.', 'date' => '2026-06-05', 'image' => ['picture' => 2, 'alt' => 'Entry image']],
                ['title' => 'Our approach to accessible UI components', 'description' => 'Accessibility isn\'t an afterthought — it\'s baked into every component we ship.', 'date' => '2026-05-28', 'image' => ['picture' => 3, 'alt' => 'Entry image']],
                ['title' => 'Building faster with Vite and Tailwind v4', 'description' => 'Our frontend pipeline now compiles in under 200ms. Here\'s the setup that got us there.', 'date' => '2026-05-15', 'image' => ['picture' => 4, 'alt' => 'Entry image']],
                ['title' => 'Why we chose Craft CMS for our clients', 'description' => 'After evaluating 7 CMSes, here\'s the real-world criteria that pushed us toward Craft.', 'date' => '2026-05-01', 'image' => ['picture' => 5, 'alt' => 'Entry image']],
                ['title' => 'API-first vs traditional CMS: a guide', 'description' => 'Not sure which architecture fits your project? We break down the trade-offs clearly.', 'date' => '2026-04-22', 'image' => ['picture' => 6, 'alt' => 'Entry image']],
            ],
            'node' => ['item', 'featuredWrapper'],
        ],
        'items.title' => [
            'type' => 'text',
            'label' => 'Title',
            'source' => 'title',
        ],
        'items.url' => [
            'type' => 'link',
            'label' => 'URL',
            'source' => 'url',
            'placeholder' => '#',
        ],
        'items.date' => [
            'type' => 'custom',
            'label' => 'Post date',
            'source' => 'postDate',
        ],
        'items.image' => [
            'type' => 'asset',
            'label' => 'Image',
            'source' => 'fl_image',
            'placeholder' => ['picture' => 1, 'alt' => 'Entry image'],
        ],
        'items.description' => [
            'type' => 'text',
            'label' => 'Excerpt',
            'source' => 'fl_excerpt',
        ],
        'items.category' => [
            'type' => 'text',
            'label' => 'Category',
            'source' => 'fl_category',
            'placeholder' => 'Mobile apps',
        ],
        'items.sectionName' => [
            'type' => 'text',
            'label' => 'Section name',
            'source' => 'section.name',
            'placeholder' => 'Blog',
        ],
        'sectionCta' => [
            'type' => 'link',
            'label' => 'Section link',
            'source' => 'fl_link',
            'placeholder' => ['label' => 'View all resources', 'url' => '#'],
            'node' => ['loadMoreRow', 'sectionCta'],
        ],
    ],
    'variants' => [
        'cards' => [
            'label' => 'Cards',
            'blocks' => ['before', 'after', 'item'],
            'nodes' => [
                [
                    'id' => 'section', 'label' => 'Section', 'tag' => 'div',
                    'children' => [
                        ['use' => 'heading', 'id' => 'heading'],
                        [
                            'id' => 'grid', 'label' => 'Grid', 'tag' => 'div',
                            'children' => [
                                [
                                    'id' => 'item', 'label' => 'Item', 'tag' => 'article', 'item' => true, 'initial' => ['style' => ['position' => 'relative', 'containerDisplay' => 'flex', 'flexDirection' => 'column', 'overflow' => 'hidden']],
                                    'children' => [
                                        ['use' => 'image', 'id' => 'image'],
                                        [
                                            'id' => 'body', 'label' => 'Body', 'tag' => 'div', 'initial' => ['style' => ['flexGrow' => 'fill']],
                                            'children' => [
                                                ['id' => 'meta', 'label' => 'Meta', 'tag' => 'div', 'children' => [['id' => 'date', 'label' => 'Date', 'tag' => 'time', 'profile' => 'tag:span']]],
                                                ['id' => 'title', 'label' => 'Title', 'tag' => 'h3'],
                                                ['id' => 'description', 'label' => 'Description', 'tag' => 'p'],
                                            ],
                                        ],
                                        ['use' => 'button', 'id' => 'button', 'initial' => ['style' => ['containerDisplay' => 'inline', 'alignItems' => 'center', 'alignSelf' => 'left']]],
                                        $cardLink('link', 'Card link'),
                                    ],
                                ],
                            ],
                        ],
                        [
                            'id' => 'loadMoreRow', 'label' => 'Link row', 'tag' => 'div', 'hidden' => true,
                            'initial' => ['style' => ['marginTop' => '10', 'textAlign' => 'center']],
                            'children' => [
                                ['use' => 'button', 'id' => 'loadMore', 'label' => 'Link button', 'initial' => ['style' => ['containerDisplay' => 'inline', 'alignItems' => 'center']]],
                            ],
                        ],
                    ],
                ],
            ],
        ],
        'portfolio' => [
            'label' => 'Portfolio',
            'blocks' => ['before', 'after', 'item'],
            'nodes' => [
                [
                    'id' => 'section', 'label' => 'Section', 'tag' => 'div',
                    'children' => [
                        ['use' => 'heading', 'id' => 'heading'],
                        [
                            'id' => 'grid', 'label' => 'Grid', 'tag' => 'div',
                            'children' => [
                                [
                                    'id' => 'item', 'label' => 'Item', 'tag' => 'article', 'item' => true, 'initial' => ['style' => ['position' => 'relative', 'containerDisplay' => 'flex', 'flexDirection' => 'column', 'overflow' => 'hidden']],
                                    'children' => [
                                        ['use' => 'image', 'id' => 'image'],
                                        [
                                            'id' => 'body', 'label' => 'Body', 'tag' => 'div', 'initial' => ['style' => ['flexGrow' => 'fill']],
                                            'children' => [
                                                ['id' => 'meta', 'label' => 'Meta', 'tag' => 'div', 'initial' => ['style' => ['position' => 'absolute', 'top' => '4', 'left' => '4']]],
                                                ['id' => 'title', 'label' => 'Title', 'tag' => 'h3', 'initial' => ['style' => ['position' => 'absolute', 'bottom' => '0', 'left' => '0', 'right' => '0']]],
                                            ],
                                        ],
                                        ['use' => 'button', 'id' => 'button', 'initial' => ['style' => ['containerDisplay' => 'inline', 'alignItems' => 'center', 'alignSelf' => 'left']]],
                                        $cardLink('link', 'Card link'),
                                    ],
                                ],
                            ],
                        ],
                        [
                            'id' => 'loadMoreRow', 'label' => 'Link row', 'tag' => 'div', 'hidden' => true,
                            'initial' => ['style' => ['marginTop' => '10', 'textAlign' => 'center']],
                            'children' => [
                                ['use' => 'button', 'id' => 'loadMore', 'label' => 'Link button', 'initial' => ['style' => ['containerDisplay' => 'inline', 'alignItems' => 'center']]],
                            ],
                        ],
                    ],
                ],
            ],
        ],
        'featured' => [
            'label' => 'Featured',
            'blocks' => ['before', 'after', 'item'],
            'nodes' => [
                [
                    'id' => 'section', 'label' => 'Section', 'tag' => 'div',
                    'children' => [
                        ['use' => 'heading', 'id' => 'heading'],
                        [
                            'id' => 'featuredWrapper', 'label' => 'Featured', 'tag' => 'div', 'initial' => ['style' => ['position' => 'relative', 'overflow' => 'hidden']],
                            'children' => [
                                [
                                    'id' => 'featuredContent', 'label' => 'Featured content', 'tag' => 'div',
                                    'children' => [
                                        ['id' => 'featuredLabel', 'label' => 'Label', 'tag' => 'span'],
                                        ['id' => 'featuredTitle', 'label' => 'Title', 'tag' => 'h2'],
                                        ['id' => 'featuredDescription', 'label' => 'Description', 'tag' => 'p'],
                                        ['use' => 'button', 'id' => 'featuredButton', 'initial' => ['style' => ['containerDisplay' => 'inline', 'alignItems' => 'center', 'alignSelf' => 'left']]],
                                    ],
                                ],
                                [
                                    'id' => 'featuredImageCol', 'label' => 'Featured image column', 'tag' => 'div', 'initial' => ['style' => ['position' => 'relative']],
                                    'children' => [
                                        ['use' => 'image', 'id' => 'featuredImage', 'label' => 'Featured image'],
                                    ],
                                ],
                                $cardLink('featuredLink', 'Featured card link'),
                            ],
                        ],
                        [
                            'id' => 'grid', 'label' => 'Grid', 'tag' => 'div',
                            'children' => [
                                [
                                    'id' => 'item', 'label' => 'Item', 'tag' => 'article', 'item' => true, 'initial' => ['style' => ['position' => 'relative', 'containerDisplay' => 'flex', 'flexDirection' => 'column', 'overflow' => 'hidden']],
                                    'children' => [
                                        ['use' => 'image', 'id' => 'image'],
                                        [
                                            'id' => 'body', 'label' => 'Body', 'tag' => 'div', 'initial' => ['style' => ['flexGrow' => 'fill']],
                                            'children' => [
                                                ['id' => 'meta', 'label' => 'Meta', 'tag' => 'div', 'children' => [['id' => 'date', 'label' => 'Date', 'tag' => 'time', 'profile' => 'tag:span']]],
                                                ['id' => 'title', 'label' => 'Title', 'tag' => 'h3'],
                                            ],
                                        ],
                                        ['use' => 'button', 'id' => 'button', 'initial' => ['style' => ['containerDisplay' => 'inline', 'alignItems' => 'center', 'alignSelf' => 'left']]],
                                        $cardLink('link', 'Card link'),
                                    ],
                                ],
                            ],
                        ],
                        [
                            'id' => 'sectionCta', 'label' => 'Section CTA', 'tag' => 'div', 'hidden' => true,
                            'children' => [
                                [
                                    'use' => 'button', 'id' => 'sectionCtaButton', 'label' => 'Section CTA button', 'defaultStyle' => false,
                                    'initial' => ['style' => [
                                        'textStyle' => 'body-md',
                                        'paddingX' => '8', 'paddingY' => '3', 'bgColor' => 'primary-500', 'textColor' => 'white',
                                        'borderRadius' => 'full', 'textSize' => 'text-sm', 'fontWeight' => 'semibold',
                                        'containerDisplay' => 'inline', 'alignItems' => 'center',
                                    ]],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ],
    ],
    'editor' => [
        'previewStates' => [],
        'repeat' => ['prop' => 'items', 'default' => 6, 'min' => 1, 'max' => 9],
        // P2 §10.6: the featured variant previews with 3 items.
        'variants' => ['featured' => ['repeat' => ['default' => 3]]],
        // The button template picks self-stretch or self-start from the button's own w-full.
        'serverNodes' => ['button'],
    ],
];
