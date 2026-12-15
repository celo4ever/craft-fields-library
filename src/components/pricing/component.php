<?php

// Pricing (docs/specs/PRICING.md): an optional section heading above the plans an editor writes, each with a name, a
// description, a price and its period (and a yearly price), its features and a button. One content model, two
// layouts: the cards variant draws each plan as a card, the table variant draws the plans as the columns of a
// comparison table whose rows are their features (render\views\PricingTable).
//
// The featured plan: an editor turns «Featured» on for the plan the page recommends, and gives it a badge («Most
// popular»). That plan draws through its own nodes, each the shared node's id after 'featured' (card →
// featuredCard, cellValue → featuredCellValue), so the preset styles it apart, as the footer's header switch picks
// the markup of a column: the content picks the plan, never a style. Any plan may show a badge.
//
// The billing switch: the cards variant's 'switch' (hidden in a new preset) shows the yearly price rows in place of
// the monthly ones; resources/runtime/pricing.js swaps them and marks the pressed button active (HOOKS.md §13), so
// the switch's buttons take the active look (editor.active names them). A plan with no yearly price keeps its monthly row. The
// editor previews the yearly prices while one of their rows is selected (the preview state 'yearly'). The table
// shows the monthly prices only.
//
// Items: one fl_pricing_plan block per plan, its 'plans.*' props sources relative to one block: instances of
// fl_simpleLabel (planName, badge, price, period, yearlyPrice, yearlyPeriod), fl_excerpt (planDescription),
// fl_light_switch (featured), fl_link, and the list fl_pricing_features of fl_pricing_feature blocks: instances of
// fl_simpleLabel (label, featureValue, featureGroup) and fl_light_switch (excluded, «Not included»).
return [
    'handle' => 'pricing',
    'name' => 'Pricing',
    'description' => 'Plans with their prices and features, as cards or as a comparison table, one of them featured; a monthly and yearly switch if the preset shows it.',
    'category' => 'modules',
    'icon' => 'pricing',
    // The Craft icon the CP's sidebar lists it with.
    'cpIcon' => 'tags',
    'settingsVersion' => 1,
    'craft' => [
        'entryType' => 'fl_pricing_module',
        'engine' => 'modules',
        'presetField' => 'fl_pricing_dropdown',
        'global' => null,
    ],
    // The main heading, whose tag a block may choose (P12, fl_heading_tag).
    'heading' => 'heading.title',
    'props' => [
        'heading' => [
            'use' => 'heading',
            'source' => 'fl_section_titles',
            'placeholders' => [
                'chip' => 'Pricing',
                'title' => 'A plan for every size of team',
                'subtitle' => 'Change or cancel at any time',
                'description' => 'Every plan has the editor and the presets; the larger ones add more sites and the Figma imports.',
            ],
        ],
        'monthlyLabel' => [
            'type' => 'text',
            'label' => 'Monthly label',
            'source' => 'monthlyLabel',
            'placeholder' => 'Monthly',
        ],
        'yearlyLabel' => [
            'type' => 'text',
            'label' => 'Yearly label',
            'source' => 'yearlyLabel',
            'placeholder' => 'Yearly',
        ],
        'yearlyNote' => [
            'type' => 'text',
            'label' => 'Yearly note',
            'source' => 'yearlyNote',
            'placeholder' => 'Two months free',
        ],
        'plans' => [
            'type' => 'blocks',
            'label' => 'Plans',
            'source' => 'fl_pricing_plans',
            'placeholder' => [
                [
                    'name' => 'Solo', 'badge' => null, 'featured' => false,
                    'description' => 'For one person running one site.',
                    'price' => '$9', 'period' => '/month', 'yearlyPrice' => '$90', 'yearlyPeriod' => '/year',
                    'features' => [
                        ['label' => 'Sites', 'value' => '1', 'excluded' => false, 'group' => 'Basics'],
                        ['label' => 'Editor and presets', 'value' => null, 'excluded' => false, 'group' => 'Basics'],
                        ['label' => 'Figma imports', 'value' => null, 'excluded' => true, 'group' => 'Imports'],
                        ['label' => 'Review line', 'value' => null, 'excluded' => true, 'group' => 'Imports'],
                        ['label' => 'Email support', 'value' => null, 'excluded' => false, 'group' => 'Support'],
                    ],
                    'button' => ['label' => 'Start with Solo', 'url' => '#'],
                ],
                [
                    'name' => 'Team', 'badge' => 'Most popular', 'featured' => true,
                    'description' => 'For a small team that builds sites for others.',
                    'price' => '$29', 'period' => '/month', 'yearlyPrice' => '$290', 'yearlyPeriod' => '/year',
                    'features' => [
                        ['label' => 'Sites', 'value' => '5', 'excluded' => false, 'group' => 'Basics'],
                        ['label' => 'Editor and presets', 'value' => null, 'excluded' => false, 'group' => 'Basics'],
                        ['label' => 'Figma imports', 'value' => null, 'excluded' => false, 'group' => 'Imports'],
                        ['label' => 'Review line', 'value' => null, 'excluded' => true, 'group' => 'Imports'],
                        ['label' => 'Email support', 'value' => null, 'excluded' => false, 'group' => 'Support'],
                    ],
                    'button' => ['label' => 'Start with Team', 'url' => '#'],
                ],
                [
                    'name' => 'Agency', 'badge' => null, 'featured' => false,
                    'description' => 'For a studio with many clients and a review process.',
                    'price' => 'Custom', 'period' => null, 'yearlyPrice' => null, 'yearlyPeriod' => null,
                    'features' => [
                        ['label' => 'Sites', 'value' => 'Unlimited', 'excluded' => false, 'group' => 'Basics'],
                        ['label' => 'Editor and presets', 'value' => null, 'excluded' => false, 'group' => 'Basics'],
                        ['label' => 'Figma imports', 'value' => null, 'excluded' => false, 'group' => 'Imports'],
                        ['label' => 'Review line', 'value' => null, 'excluded' => false, 'group' => 'Imports'],
                        ['label' => 'Email support', 'value' => null, 'excluded' => false, 'group' => 'Support'],
                        ['label' => 'A named contact', 'value' => null, 'excluded' => false, 'group' => 'Support'],
                    ],
                    'button' => ['label' => 'Talk to us', 'url' => '#'],
                ],
            ],
            'node' => ['plans', 'scroller'],
        ],
        'plans.name' => [
            'type' => 'text',
            'label' => 'Name',
            'source' => 'planName',
        ],
        'plans.badge' => [
            'type' => 'text',
            'label' => 'Badge',
            'source' => 'badge',
        ],
        'plans.featured' => [
            'type' => 'custom',
            'label' => 'Featured',
            'source' => 'featured',
        ],
        'plans.description' => [
            'type' => 'text',
            'label' => 'Description',
            'source' => 'planDescription',
        ],
        'plans.price' => [
            'type' => 'text',
            'label' => 'Price',
            'source' => 'price',
        ],
        'plans.period' => [
            'type' => 'text',
            'label' => 'Period',
            'source' => 'period',
        ],
        'plans.yearlyPrice' => [
            'type' => 'text',
            'label' => 'Yearly price',
            'source' => 'yearlyPrice',
        ],
        'plans.yearlyPeriod' => [
            'type' => 'text',
            'label' => 'Yearly period',
            'source' => 'yearlyPeriod',
        ],
        'plans.features' => [
            'type' => 'blocks',
            'label' => 'Features',
            'source' => 'fl_pricing_features',
        ],
        'plans.features.label' => [
            'type' => 'text',
            'label' => 'Feature',
            'source' => 'label',
        ],
        'plans.features.value' => [
            'type' => 'text',
            'label' => 'Value',
            'source' => 'featureValue',
        ],
        'plans.features.excluded' => [
            'type' => 'custom',
            'label' => 'Not included',
            'source' => 'excluded',
        ],
        'plans.features.group' => [
            'type' => 'text',
            'label' => 'Group',
            'source' => 'featureGroup',
        ],
        'plans.button' => [
            'type' => 'link',
            'label' => 'Button',
            'source' => 'fl_link',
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
                            'id' => 'switch', 'label' => 'Billing switch', 'tag' => 'div', 'hidden' => true,
                            'children' => [
                                ['id' => 'switchButton', 'label' => 'Switch button', 'tag' => 'button', 'profile' => 'tag:span', 'initial' => ['style' => ['cursor' => 'pointer'], 'focusRing' => 'outside']],
                                ['id' => 'switchNote', 'label' => 'Switch note', 'tag' => 'span'],
                            ],
                        ],
                        [
                            'id' => 'plans', 'label' => 'Plans', 'tag' => 'div',
                            'children' => [
                                [
                                    'id' => 'card', 'label' => 'Plan', 'tag' => 'div', 'item' => true,
                                    'children' => [
                                        ['id' => 'badge', 'label' => 'Badge', 'tag' => 'span'],
                                        ['id' => 'name', 'label' => 'Name', 'tag' => 'h3'],
                                        ['id' => 'description', 'label' => 'Description', 'tag' => 'p'],
                                        [
                                            'id' => 'pricing', 'label' => 'Price row', 'tag' => 'div',
                                            'children' => [
                                                ['id' => 'price', 'label' => 'Price', 'tag' => 'span'],
                                                ['id' => 'period', 'label' => 'Period', 'tag' => 'span'],
                                            ],
                                        ],
                                        [
                                            'id' => 'yearlyPricing', 'label' => 'Yearly price row', 'tag' => 'div',
                                            'children' => [
                                                ['id' => 'yearlyPrice', 'label' => 'Yearly price', 'tag' => 'span'],
                                                ['id' => 'yearlyPeriod', 'label' => 'Yearly period', 'tag' => 'span'],
                                            ],
                                        ],
                                        ['use' => 'button', 'id' => 'button', 'controls' => ['+justifyContent'], 'initial' => ['style' => ['containerDisplay' => 'inline', 'alignItems' => 'center', 'justifyContent' => 'center']]],
                                        [
                                            'id' => 'features', 'label' => 'Features', 'tag' => 'ul', 'profile' => 'tag:div',
                                            'children' => [
                                                [
                                                    'id' => 'feature', 'label' => 'Feature', 'tag' => 'li', 'profile' => 'tag:div',
                                                    'children' => [
                                                        ['id' => 'featureIcon', 'label' => 'Check', 'tag' => 'svg', 'controls' => ['imageWidth', 'imageHeight', 'textColor', 'opacity', 'flexShrink'], 'initial' => ['style' => ['imageWidth' => '4', 'imageHeight' => '4', 'flexShrink' => 'shrink-0']]],
                                                        ['id' => 'featureLabel', 'label' => 'Label', 'tag' => 'span'],
                                                        ['id' => 'featureValue', 'label' => 'Value', 'tag' => 'span'],
                                                    ],
                                                ],
                                                [
                                                    'id' => 'excludedFeature', 'label' => 'Feature not included', 'tag' => 'li', 'profile' => 'tag:div',
                                                    'children' => [
                                                        ['id' => 'excludedIcon', 'label' => 'Dash', 'tag' => 'svg', 'controls' => ['imageWidth', 'imageHeight', 'textColor', 'opacity', 'flexShrink'], 'initial' => ['style' => ['imageWidth' => '4', 'imageHeight' => '4', 'flexShrink' => 'shrink-0']]],
                                                        ['id' => 'excludedLabel', 'label' => 'Label', 'tag' => 'span', 'children' => [['id' => 'excludedNote', 'label' => 'Not included (screen readers)', 'tag' => 'span', 'initial' => ['style' => ['cssVisibility' => 'screen-reader']]]]],
                                                    ],
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                                [
                                    'id' => 'featuredCard', 'label' => 'Featured plan', 'tag' => 'div', 'item' => true,
                                    'children' => [
                                        ['id' => 'featuredBadge', 'label' => 'Badge', 'tag' => 'span'],
                                        ['id' => 'featuredName', 'label' => 'Name', 'tag' => 'h3'],
                                        ['id' => 'featuredDescription', 'label' => 'Description', 'tag' => 'p'],
                                        [
                                            'id' => 'featuredPricing', 'label' => 'Price row', 'tag' => 'div',
                                            'children' => [
                                                ['id' => 'featuredPrice', 'label' => 'Price', 'tag' => 'span'],
                                                ['id' => 'featuredPeriod', 'label' => 'Period', 'tag' => 'span'],
                                            ],
                                        ],
                                        [
                                            'id' => 'featuredYearlyPricing', 'label' => 'Yearly price row', 'tag' => 'div',
                                            'children' => [
                                                ['id' => 'featuredYearlyPrice', 'label' => 'Yearly price', 'tag' => 'span'],
                                                ['id' => 'featuredYearlyPeriod', 'label' => 'Yearly period', 'tag' => 'span'],
                                            ],
                                        ],
                                        ['use' => 'button', 'id' => 'featuredButton', 'label' => 'Button', 'controls' => ['+justifyContent'], 'initial' => ['style' => ['containerDisplay' => 'inline', 'alignItems' => 'center', 'justifyContent' => 'center']]],
                                        [
                                            'id' => 'featuredFeatures', 'label' => 'Features', 'tag' => 'ul', 'profile' => 'tag:div',
                                            'children' => [
                                                [
                                                    'id' => 'featuredFeature', 'label' => 'Feature', 'tag' => 'li', 'profile' => 'tag:div',
                                                    'children' => [
                                                        ['id' => 'featuredFeatureIcon', 'label' => 'Check', 'tag' => 'svg', 'controls' => ['imageWidth', 'imageHeight', 'textColor', 'opacity', 'flexShrink'], 'initial' => ['style' => ['imageWidth' => '4', 'imageHeight' => '4', 'flexShrink' => 'shrink-0']]],
                                                        ['id' => 'featuredFeatureLabel', 'label' => 'Label', 'tag' => 'span'],
                                                        ['id' => 'featuredFeatureValue', 'label' => 'Value', 'tag' => 'span'],
                                                    ],
                                                ],
                                                [
                                                    'id' => 'featuredExcludedFeature', 'label' => 'Feature not included', 'tag' => 'li', 'profile' => 'tag:div',
                                                    'children' => [
                                                        ['id' => 'featuredExcludedIcon', 'label' => 'Dash', 'tag' => 'svg', 'controls' => ['imageWidth', 'imageHeight', 'textColor', 'opacity', 'flexShrink'], 'initial' => ['style' => ['imageWidth' => '4', 'imageHeight' => '4', 'flexShrink' => 'shrink-0']]],
                                                        ['id' => 'featuredExcludedLabel', 'label' => 'Label', 'tag' => 'span'],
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
        'table' => [
            'label' => 'Comparison table',
            'blocks' => ['before', 'after'],
            'nodes' => [
                [
                    'id' => 'section', 'label' => 'Section', 'tag' => 'div',
                    'children' => [
                        ['use' => 'heading', 'id' => 'heading'],
                        [
                            'id' => 'scroller', 'label' => 'Scroll area', 'tag' => 'div', 'focusable' => true,
                            'initial' => ['style' => ['position' => 'relative', 'overflowX' => 'auto', 'contain' => 'inline-size'], 'focusRing' => 'inside'],
                            'children' => [
                                [
                                    'id' => 'table', 'label' => 'Table', 'tag' => 'table', 'profile' => 'tag:div',
                                    'initial' => ['style' => ['borderCollapse' => 'collapse']],
                                    'children' => [
                                        ['id' => 'caption', 'label' => 'Caption (screen readers)', 'tag' => 'caption', 'profile' => 'tag:span', 'initial' => ['style' => ['textStyle' => 'body-md', 'textColor' => 'ink-soft', 'cssVisibility' => 'screen-reader']]],
                                        [
                                            'id' => 'tableHead', 'label' => 'Head', 'tag' => 'thead', 'profile' => 'tag:div',
                                            'children' => [
                                        [
                                            'id' => 'planRow', 'label' => 'Plans row', 'tag' => 'tr', 'profile' => 'tag:div',
                                            'children' => [
                                                ['id' => 'corner', 'label' => 'Corner', 'tag' => 'td', 'profile' => 'tag:div'],
                                                [
                                                    'id' => 'planHead', 'label' => 'Plan', 'tag' => 'th', 'profile' => 'tag:div', 'initial' => ['style' => ['verticalAlign' => 'top']],
                                                    'children' => [
                                                        ['id' => 'planBadge', 'label' => 'Badge', 'tag' => 'span'],
                                                        ['id' => 'planName', 'label' => 'Name', 'tag' => 'span'],
                                                    ],
                                                ],
                                                [
                                                    'id' => 'featuredPlanHead', 'label' => 'Featured plan', 'tag' => 'th', 'profile' => 'tag:div', 'initial' => ['style' => ['verticalAlign' => 'top']],
                                                    'children' => [
                                                        ['id' => 'featuredPlanBadge', 'label' => 'Badge', 'tag' => 'span'],
                                                        ['id' => 'featuredPlanName', 'label' => 'Name', 'tag' => 'span'],
                                                    ],
                                                ],
                                            ],
                                        ],
                                        [
                                            'id' => 'priceRow', 'label' => 'Prices row', 'tag' => 'tr', 'profile' => 'tag:div',
                                            'children' => [
                                                [
                                                    'id' => 'planCell', 'label' => 'Plan price', 'tag' => 'td', 'profile' => 'tag:div', 'initial' => ['style' => ['verticalAlign' => 'top']],
                                                    'children' => [
                                                        ['id' => 'planPrice', 'label' => 'Price', 'tag' => 'span'],
                                                        ['id' => 'planPeriod', 'label' => 'Period', 'tag' => 'span'],
                                                        ['use' => 'button', 'id' => 'planButton', 'label' => 'Button', 'controls' => ['+justifyContent'], 'initial' => ['style' => ['containerDisplay' => 'inline', 'alignItems' => 'center', 'justifyContent' => 'center']]],
                                                    ],
                                                ],
                                                [
                                                    'id' => 'featuredPlanCell', 'label' => 'Featured plan price', 'tag' => 'td', 'profile' => 'tag:div', 'initial' => ['style' => ['verticalAlign' => 'top']],
                                                    'children' => [
                                                        ['id' => 'featuredPlanPrice', 'label' => 'Price', 'tag' => 'span'],
                                                        ['id' => 'featuredPlanPeriod', 'label' => 'Period', 'tag' => 'span'],
                                                        ['use' => 'button', 'id' => 'featuredPlanButton', 'label' => 'Button', 'controls' => ['+justifyContent'], 'initial' => ['style' => ['containerDisplay' => 'inline', 'alignItems' => 'center', 'justifyContent' => 'center']]],
                                                    ],
                                                ],
                                            ],
                                        ],
                                            ],
                                        ],
                                        [
                                            'id' => 'rowGroup', 'label' => 'Row group', 'tag' => 'tbody', 'profile' => 'tag:div',
                                            'children' => [
                                        [
                                            'id' => 'groupRow', 'label' => 'Group row', 'tag' => 'tr', 'profile' => 'tag:div',
                                            'children' => [
                                                ['id' => 'groupLabel', 'label' => 'Group', 'tag' => 'th', 'profile' => 'tag:div'],
                                            ],
                                        ],
                                        [
                                            'id' => 'row', 'label' => 'Feature row', 'tag' => 'tr', 'profile' => 'tag:div',
                                            'children' => [
                                                ['id' => 'rowLabel', 'label' => 'Feature', 'tag' => 'th', 'profile' => 'tag:div'],
                                                [
                                                    'id' => 'cell', 'label' => 'Cell', 'tag' => 'td', 'profile' => 'tag:div',
                                                    'children' => [
                                                        ['id' => 'cellValue', 'label' => 'Value', 'tag' => 'span'],
                                                        ['id' => 'cellNote', 'label' => 'Included or not (screen readers)', 'tag' => 'span', 'initial' => ['style' => ['cssVisibility' => 'screen-reader']]],
                                                        ['id' => 'cellCheck', 'label' => 'Check', 'tag' => 'svg', 'controls' => ['containerDisplay', 'imageWidth', 'imageHeight', 'textColor', 'opacity'], 'initial' => ['style' => ['containerDisplay' => 'inline-block', 'imageWidth' => '5', 'imageHeight' => '5']]],
                                                        ['id' => 'cellDash', 'label' => 'Dash', 'tag' => 'svg', 'controls' => ['containerDisplay', 'imageWidth', 'imageHeight', 'textColor', 'opacity'], 'initial' => ['style' => ['containerDisplay' => 'inline-block', 'imageWidth' => '5', 'imageHeight' => '5']]],
                                                    ],
                                                ],
                                                [
                                                    'id' => 'featuredCell', 'label' => 'Featured cell', 'tag' => 'td', 'profile' => 'tag:div',
                                                    'children' => [
                                                        ['id' => 'featuredCellValue', 'label' => 'Value', 'tag' => 'span'],
                                                        ['id' => 'featuredCellCheck', 'label' => 'Check', 'tag' => 'svg', 'controls' => ['containerDisplay', 'imageWidth', 'imageHeight', 'textColor', 'opacity'], 'initial' => ['style' => ['containerDisplay' => 'inline-block', 'imageWidth' => '5', 'imageHeight' => '5']]],
                                                        ['id' => 'featuredCellDash', 'label' => 'Dash', 'tag' => 'svg', 'controls' => ['containerDisplay', 'imageWidth', 'imageHeight', 'textColor', 'opacity'], 'initial' => ['style' => ['containerDisplay' => 'inline-block', 'imageWidth' => '5', 'imageHeight' => '5']]],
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
        ],
    ],
    'editor' => [
        'previewStates' => [
            ['key' => 'yearly', 'label' => 'Yearly prices', 'reveals' => ['yearlyPricing', 'featuredYearlyPricing']],
        ],
        'repeat' => ['prop' => 'plans', 'default' => 3, 'min' => 1, 'max' => 4],
        'active' => ['switchButton'],
    ],
];
