<?php

use celo4ever\fieldslibrary\manifest\ComponentDefinition;
use celo4ever\fieldslibrary\manifest\SettingsValidator;

require_once dirname(__DIR__) . '/support.php';

// The Pricing manifest (docs/specs/PRICING.md): one content model drawn as cards or as a comparison table, the
// featured plan's own nodes, the billing switch a new preset hides, and the active look its pressed button takes.
// The shared checks of every component live in AllComponentsTest.php; this file pins the Pricing decisions.

// Pre:  none
// Post: returns the loaded Pricing definition
function fl_pricing(): ComponentDefinition
{
    return fl_mf_library()->get('pricing');
}

it('identifies the pricing block and its Craft wiring', function () {
    $pricing = fl_pricing();

    expect([$pricing->handle(), $pricing->name(), $pricing->category(), $pricing->icon(), $pricing->settingsVersion()])->toBe(['pricing', 'Pricing', 'modules', 'pricing', 1])
        ->and($pricing->craft())->toBe(['entryType' => 'fl_pricing_module', 'engine' => 'modules', 'presetField' => 'fl_pricing_dropdown', 'global' => null])
        ->and($pricing->variantNames())->toBe(['cards', 'table'])
        ->and($pricing->tabs())->toBeFalse()
        ->and([$pricing->takesActiveState('active', 'switchButton'), $pricing->takesActiveState('active', 'card'), $pricing->takesActiveState('activeTab', 'switchButton')])->toBe([true, false, false]);
});

it('draws the featured plan through its own nodes beside the shared ones, and hides the switch in a new preset', function () {
    $nodes = array_column(fl_pricing()->nodes('cards'), null, 'id');
    $tree = static fn (string ...$ids): array => array_map(static fn (string $id): array => [$nodes[$id]['tag'], $nodes[$id]['parent']], array_combine($ids, $ids));

    expect($tree('switch', 'switchButton', 'switchNote', 'plans', 'card', 'featuredCard', 'badge', 'featuredBadge', 'yearlyPricing', 'featuredYearlyPricing', 'button', 'featuredButton', 'features', 'feature', 'excludedFeature', 'featuredFeatures'))->toBe([
        'switch' => ['div', 'section'],
        'switchButton' => ['button', 'switch'],
        'switchNote' => ['span', 'switch'],
        'plans' => ['div', 'section'],
        'card' => ['div', 'plans'],
        'featuredCard' => ['div', 'plans'],
        'badge' => ['span', 'card'],
        'featuredBadge' => ['span', 'featuredCard'],
        'yearlyPricing' => ['div', 'card'],
        'featuredYearlyPricing' => ['div', 'featuredCard'],
        'button' => ['a', 'card'],
        'featuredButton' => ['a', 'featuredCard'],
        'features' => ['ul', 'card'],
        'feature' => ['li', 'features'],
        'excludedFeature' => ['li', 'features'],
        'featuredFeatures' => ['ul', 'featuredCard'],
    ])
        ->and(fl_pricing()->initialSettings('cards')['nodes']['switch'])->toBe(['style' => ['visibility' => 'hidden']])
        ->and([$nodes['card']['item'], $nodes['featuredCard']['item']])->toBe([true, true])
        ->and(fl_pricing()->tagChoices('cards', 'name'))->toBe(ComponentDefinition::TEXT_TAGS);
});

it('names every featured node after its shared one, so the two plans differ only in their styles', function (string $variant) {
    $ids = array_column(fl_pricing()->nodes($variant), 'id');
    $featured = array_values(array_filter($ids, static fn (string $id): bool => str_starts_with($id, 'featured')));

    expect($featured)->not->toBe([])
        ->and(array_map(static fn (string $id): string => lcfirst(substr($id, 8)), $featured))->each->toBeIn($ids);
})->with(['cards', 'table']);

it('lays the comparison out as a table: a plans row of headers, a prices row, group rows and feature rows of a header and a cell per plan', function () {
    $nodes = array_column(fl_pricing()->nodes('table'), null, 'id');
    $tags = static fn (string ...$ids): array => array_map(static fn (string $id): string => $nodes[$id]['tag'], array_combine($ids, $ids));

    expect($tags('scroller', 'table', 'planRow', 'corner', 'planHead', 'featuredPlanHead', 'priceRow', 'planCell', 'featuredPlanCell', 'groupRow', 'groupLabel', 'row', 'rowLabel', 'cell', 'featuredCell'))->toBe([
        'scroller' => 'div', 'table' => 'table', 'planRow' => 'tr', 'corner' => 'td', 'planHead' => 'th', 'featuredPlanHead' => 'th',
        'priceRow' => 'tr', 'planCell' => 'td', 'featuredPlanCell' => 'td',
        'groupRow' => 'tr', 'groupLabel' => 'th', 'row' => 'tr', 'rowLabel' => 'th', 'cell' => 'td', 'featuredCell' => 'td',
    ])
        ->and($nodes['table']['profile'])->toBe('tag:div')
        ->and($nodes['planButton']['fragment'])->toBe('button')
        ->and(array_map(static fn (string $id): ?string => $nodes[$id]['parent'], ['planName' => 'planName', 'planPrice' => 'planPrice', 'planButton' => 'planButton']))->toBe(['planName' => 'planHead', 'planPrice' => 'planCell', 'planButton' => 'planCell']);
});

it('reads the heading, the switch labels and one block per plan holding its features', function () {
    expect(fl_mf_prop_shape(fl_pricing()))->toBe([
        'heading.chip' => ['text', 'fl_section_titles.fl_chip_field.fl_simpleLabel'],
        'heading.chipIcon' => ['asset', 'fl_section_titles.fl_chip_field.fl_image'],
        'heading.title' => ['richText', 'fl_section_titles.fl_title_field.fl_inline_text'],
        'heading.subtitle' => ['richText', 'fl_section_titles.fl_subtitle_field.fl_inline_text'],
        'heading.description' => ['richText', 'fl_section_titles.fl_description_field.fl_simple_rich_text'],
        'monthlyLabel' => ['text', 'monthlyLabel'],
        'yearlyLabel' => ['text', 'yearlyLabel'],
        'yearlyNote' => ['text', 'yearlyNote'],
        'plans' => ['blocks', 'fl_pricing_plans'],
        'plans.name' => ['text', 'planName'],
        'plans.badge' => ['text', 'badge'],
        'plans.featured' => ['custom', 'featured'],
        'plans.description' => ['text', 'planDescription'],
        'plans.price' => ['text', 'price'],
        'plans.period' => ['text', 'period'],
        'plans.yearlyPrice' => ['text', 'yearlyPrice'],
        'plans.yearlyPeriod' => ['text', 'yearlyPeriod'],
        'plans.features' => ['blocks', 'fl_pricing_features'],
        'plans.features.label' => ['text', 'label'],
        'plans.features.value' => ['text', 'featureValue'],
        'plans.features.excluded' => ['custom', 'excluded'],
        'plans.features.group' => ['text', 'featureGroup'],
        'plans.button' => ['link', 'fl_link'],
    ]);
});

it('previews three plans, the middle one featured, with a yearly prices state, and repeats one to four', function () {
    $plans = fl_mf_placeholders(fl_pricing())['plans'];

    expect(array_column($plans, 'name'))->toBe(['Solo', 'Team', 'Agency'])
        ->and(array_column($plans, 'featured'))->toBe([false, true, false])
        ->and(fl_pricing()->editor())->toBe([
            'previewStates' => [['key' => 'yearly', 'label' => 'Yearly prices', 'reveals' => ['yearlyPricing', 'featuredYearlyPricing'], 'states' => []]],
            'repeat' => ['prop' => 'plans', 'default' => 3, 'min' => 1, 'max' => 4],
            'variants' => [], 'serverNodes' => [], 'tabs' => false, 'active' => ['switchButton'], 'states' => [],
        ]);
});

it('takes the active look on its switch button only, the element its runtime marks active, and no active tab\'s look', function () {
    $settings = ['nodes' => ['switchButton' => ['style' => ['bgColor' => ['base' => 'transparent', 'active' => 'white'], 'textColor' => ['active' => 'ink-strong']]]]];
    $elsewhere = ['nodes' => ['card' => ['style' => ['bgColor' => ['active' => 'white']]], 'switchButton' => ['style' => ['textColor' => ['md:activeTab' => 'white']]]]];

    expect(SettingsValidator::validate(fl_pricing(), 'cards', $settings, fl_mf_registry())->errors())->toBe([])
        ->and(array_map(static fn (array $e): array => [$e['path'], $e['code']], SettingsValidator::validate(fl_pricing(), 'cards', $elsewhere, fl_mf_registry())->errors()))->toBe([
            ['nodes.card.style.bgColor.active', 'state_not_allowed'],
            ['nodes.switchButton.style.textColor.md:activeTab', 'state_not_allowed'],
        ]);
});
