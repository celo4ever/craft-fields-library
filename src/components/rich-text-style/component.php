<?php

// Rich text style: the look of a long rich text (a post's body), each element it holds styled by its node: its
// paragraphs, its headings h2 to h4, its lists and their items, a list inside an item, its quotes and its links
// (P15, docs/specs/P15-EVERY-VALUE.md). It has no entry type of its own: a site template renders it with the text it
// reads from its source (fl.renderPreset('rich-text-style', null, {source: entry})), and fl.richText() gives each
// element of the text its node's classes, so the editor selects and edits them as any element.
//
// Category 'styles': a look another template uses, never a block an editor places. Its blocks, the items and a quote
// are items of the text's flow (`item`), whose first takes no space above it (the First state).
//
// Props: 'text' is the kit's rich text, fl_simple_rich_text, of the entry the template passes; the preview shows a
// text that holds every element.
return [
    'handle' => 'rich-text-style',
    'name' => 'Rich text',
    'description' => 'The look of a long text: its paragraphs, headings, lists, quotes and links.',
    'category' => 'styles',
    'icon' => 'rich-text-style',
    // The Craft icon the CP's sidebar lists it with.
    'cpIcon' => 'paragraph',
    'settingsVersion' => 1,
    'craft' => [
        'entryType' => null,
        'engine' => null,
        'presetField' => null,
        'global' => null,
    ],
    'props' => [
        'text' => [
            'type' => 'richText',
            'label' => 'Text',
            'source' => 'fl_simple_rich_text',
            'node' => 'text',
            'placeholder' => ['html' => '<p>A long text reads in the Brand: its paragraphs, headings, lists and quotes each take their own look, and <a href="#">a link</a> its accent.</p>'
                . '<h2>A heading</h2><p>Each element of the text is an element of this style, which the editor selects.</p>'
                . '<h3>A smaller heading</h3><ul><li>A list item</li><li>Another one, with a list inside it<ul><li>A nested item</li></ul></li></ul>'
                . '<h4>The smallest heading</h4><ol><li>The first step</li><li>The second step</li></ol>'
                . '<blockquote><p>A quote stands apart from the text around it.</p></blockquote><p>The text goes on after it.</p>'],
        ],
    ],
    'variants' => [
        'default' => [
            'label' => 'Rich text',
            'nodes' => [
                [
                    'id' => 'text', 'label' => 'Text', 'tag' => 'div', 'profile' => 'tag:div',
                    // The Brand's running text, which every element of the text inherits (2.20.0).
                    'initial' => ['style' => ['textStyle' => 'body-md']],
                    'children' => [
                        ['id' => 'paragraph', 'label' => 'Paragraph', 'tag' => 'p', 'profile' => 'tag:p', 'item' => true],
                        ['id' => 'heading2', 'label' => 'Heading 2', 'tag' => 'h2', 'profile' => 'tag:h2', 'item' => true],
                        ['id' => 'heading3', 'label' => 'Heading 3', 'tag' => 'h3', 'profile' => 'tag:h3', 'item' => true],
                        ['id' => 'heading4', 'label' => 'Heading 4', 'tag' => 'h4', 'profile' => 'tag:h4', 'item' => true],
                        ['id' => 'list', 'label' => 'List', 'tag' => 'ul', 'profile' => 'tag:div', 'item' => true],
                        ['id' => 'orderedList', 'label' => 'Numbered list', 'tag' => 'ol', 'profile' => 'tag:div', 'item' => true],
                        ['id' => 'item', 'label' => 'List item', 'tag' => 'li', 'profile' => 'tag:div', 'item' => true],
                        ['id' => 'nestedList', 'label' => 'List in an item', 'tag' => 'ul', 'profile' => 'tag:div'],
                        ['id' => 'nestedOrderedList', 'label' => 'Numbered list in an item', 'tag' => 'ol', 'profile' => 'tag:div'],
                        ['id' => 'quote', 'label' => 'Quote', 'tag' => 'blockquote', 'profile' => 'tag:div', 'item' => true],
                        [
                            'id' => 'link', 'label' => 'Link', 'tag' => 'a', 'profile' => 'tag:a',
                            'controls' => ['+fontWeight', '+textDecoration', '+textDecorationThickness', '+textDecorationColor', '+textUnderlineOffset'],
                            'initial' => ['focusRing' => 'outside'],
                        ],
                    ],
                ],
            ],
        ],
    ],
    'editor' => ['previewStates' => [], 'repeat' => null],
];
