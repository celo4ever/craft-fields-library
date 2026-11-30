<?php

// Timeline (docs/specs/TIMELINE.md): an optional section heading above a run of events along a line, each a fl_timeline_events
// block with when it happened, a title, a text, an image or video and a button, and a marker on the line.
//
// One variant: one side, alternating or compact are the presets' layout (insets, widths, the even item looks), not
// structure. The line ('track') and the markers are decorative; the events are an ordered list, read in order.
//
// Items: one fl_timeline_event block per event. The 'events.*' props are its fields, with sources relative to one
// block: two instances of fl_simpleLabel (when, headline), fl_simple_rich_text, fl_image_video and fl_link
// (P3-CONTRACTS §3.3).
//
// Samples: 'eventImage' stands in for each event's image in the CP preview.
return [
    'handle' => 'timeline',
    'name' => 'Timeline',
    'description' => 'Events along a line, each with when it happened, a title, a text, an image and a button; on one side, alternating or compact.',
    'category' => 'modules',
    'icon' => 'timeline',
    // The Craft icon the CP's sidebar lists it with.
    'cpIcon' => 'timeline',
    'settingsVersion' => 1,
    'craft' => [
        'entryType' => 'fl_timeline_module',
        'engine' => 'modules',
        'presetField' => 'fl_timeline_dropdown',
        'global' => null,
    ],
    // The main heading, whose tag a block may choose (P12, fl_heading_tag).
    'heading' => 'heading.title',
    'props' => [
        'heading' => [
            'use' => 'heading',
            'source' => 'fl_section_titles',
            'placeholders' => [
                'chip' => 'Our story',
                'title' => 'Ten years, four milestones',
                'subtitle' => 'From a two-person studio to a team of forty',
                'description' => 'A short description introducing this timeline.',
            ],
        ],
        'events' => [
            'type' => 'blocks',
            'label' => 'Events',
            'source' => 'fl_timeline_events',
            'placeholder' => [
                ['when' => '2016', 'headline' => 'The studio opens', 'text' => 'Two designers and one client, working from a shared office in the old town.', 'button' => ['label' => 'Read the story', 'url' => '#'], 'image' => ['picture' => 4]],
                ['when' => '2019', 'headline' => 'Our first product', 'text' => 'A booking tool built for one client, now used by two hundred small businesses.', 'button' => ['label' => 'See the product', 'url' => '#'], 'image' => ['picture' => 5]],
                ['when' => '2024', 'headline' => 'Forty people, three cities', 'text' => 'New offices in Lisbon and Berlin, and the same small teams on every project.', 'button' => ['label' => 'Meet the team', 'url' => '#'], 'image' => ['picture' => 6]],
            ],
            'node' => 'events',
        ],
        'events.when' => [
            'type' => 'text',
            'label' => 'When',
            'source' => 'when',
        ],
        'events.headline' => [
            'type' => 'text',
            'label' => 'Title',
            'source' => 'headline',
        ],
        'events.text' => [
            'type' => 'richText',
            'label' => 'Text',
            'source' => 'fl_simple_rich_text',
        ],
        'events.image' => [
            'type' => 'asset',
            'label' => 'Image',
            'source' => 'fl_image_video',
            'sample' => 'eventImage',
        ],
        'events.animation' => [
            'type' => 'animation',
            'label' => 'Animation',
            'source' => 'fl_animation',
        ],
        'events.button' => [
            'type' => 'link',
            'label' => 'Button',
            'source' => 'fl_link',
        ],
    ],
    'samples' => [
        'eventImage' => ['label' => 'Preview image'],
    ],
    'variants' => [
        'default' => [
            'label' => 'Timeline',
            'blocks' => ['before', 'after', 'item'],
            'nodes' => [
                [
                    'id' => 'section', 'label' => 'Section', 'tag' => 'div',
                    'children' => [
                        ['use' => 'heading', 'id' => 'heading'],
                        [
                            // The line and the events, the box the line spans.
                            'id' => 'events', 'label' => 'Events', 'tag' => 'div', 'initial' => ['style' => ['position' => 'relative']],
                            'children' => [
                                ['id' => 'track', 'label' => 'Line', 'tag' => 'div'],
                                [
                                    'id' => 'list', 'label' => 'List', 'tag' => 'ol', 'profile' => 'tag:div',
                                    'children' => [
                                        [
                                            'id' => 'event', 'label' => 'Event', 'tag' => 'li', 'profile' => 'tag:div', 'item' => true,
                                            'children' => [
                                                ['id' => 'marker', 'label' => 'Marker', 'tag' => 'span'],
                                                ['id' => 'when', 'label' => 'When', 'tag' => 'p'],
                                                [
                                                    'id' => 'card', 'label' => 'Card', 'tag' => 'div',
                                                    'children' => [
                                                        ['id' => 'title', 'label' => 'Title', 'tag' => 'h3'],
                                                        ['id' => 'text', 'label' => 'Text', 'tag' => 'div', 'profile' => 'tag:p'],
                                                        ['use' => 'image', 'id' => 'media', 'label' => 'Image', 'sample' => 'eventImage', 'video' => true, 'animation' => true],
                                                        ['use' => 'button', 'id' => 'button', 'initial' => ['style' => ['containerDisplay' => 'inline', 'alignItems' => 'center']]],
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
        'previewStates' => [],
        'repeat' => ['prop' => 'events', 'default' => 3, 'min' => 1, 'max' => 12],
    ],
];
