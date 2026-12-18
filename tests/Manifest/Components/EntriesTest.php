<?php

use celo4ever\fieldslibrary\manifest\ComponentDefinition;
use celo4ever\fieldslibrary\manifest\SettingsValidator;

require_once dirname(__DIR__) . '/support.php';

// The Entries manifest (docs/specs/P2-CONTRACTS.md §1, §5, §6.4): its three variant trees, the three buttons,
// toggles, props, placeholders and repeat config. The shared checks of every component live in
// AllComponentsTest.php; this file pins the Entries-specific decisions.

// The heading subtree every variant shares.
const FL_ENTRIES_HEADING = [
    'section' => ['div', null, false, null],
    'heading' => ['div', 'section', false, 'heading'],
    'heading.chip' => ['span', 'heading', false, 'heading'],
    'heading.chipIcon' => ['img', 'heading.chip', false, 'heading'],
    'heading.title' => ['h2', 'heading', false, 'heading'],
    'heading.subtitle' => ['p', 'heading', false, 'heading'],
    'heading.description' => ['div', 'heading', false, 'heading'],
];

// Pre:  none
// Post: returns the loaded Entries definition
function fl_entries(): ComponentDefinition
{
    return fl_mf_library()->get('entries');
}

// Pre:  $variant is an Entries variant
// Post: returns node id => [tag, parent, hidden, fragment] for every node of $variant
function fl_entries_shape(string $variant): array
{
    return array_map(
        static fn (array $n): array => [$n['tag'], $n['parent'], $n['hidden'], $n['fragment']],
        array_column(fl_entries()->nodes($variant), null, 'id'),
    );
}

it('identifies the Entries and its Craft wiring', function () {
    $entries = fl_entries();

    expect([$entries->handle(), $entries->name(), $entries->category(), $entries->icon(), $entries->settingsVersion()])->toBe(['entries', 'Entries', 'modules', 'entries', 1])
        ->and($entries->craft())->toBe(['entryType' => 'fl_entries_module', 'engine' => 'modules', 'presetField' => 'fl_entries_style', 'global' => null])
        ->and($entries->variantNames())->toBe(['cards', 'portfolio', 'featured']);
});

it('has the variant trees: ids, tags, parents and hidden nodes', function () {
    $grid = [
        'grid' => ['div', 'section', false, null],
        'item' => ['article', 'grid', false, null],
        'image' => ['img', 'item', false, 'image'],
        'body' => ['div', 'item', false, null],
        'meta' => ['div', 'body', false, null],
        'date' => ['time', 'meta', false, null],
        'title' => ['h3', 'body', false, null],
    ];
    // A card's link as a whole (docs/specs/CARD-LINK.md): the card's last element, hidden in a new preset.
    $button = ['button' => ['a', 'item', false, 'button'], 'link' => ['a', 'item', true, null]];
    $loadMore = ['loadMoreRow' => ['div', 'section', true, null], 'loadMore' => ['a', 'loadMoreRow', false, 'button']];
    $portfolio = $grid;
    unset($portfolio['date']);

    expect(fl_entries_shape('cards'))->toBe(FL_ENTRIES_HEADING + $grid + ['description' => ['p', 'body', false, null]] + $button + $loadMore)
        ->and(fl_entries_shape('portfolio'))->toBe(FL_ENTRIES_HEADING + $portfolio + $button + $loadMore)
        ->and(fl_entries_shape('featured'))->toBe(FL_ENTRIES_HEADING + [
            'featuredWrapper' => ['div', 'section', false, null],
            'featuredContent' => ['div', 'featuredWrapper', false, null],
            'featuredLabel' => ['span', 'featuredContent', false, null],
            'featuredTitle' => ['h2', 'featuredContent', false, null],
            'featuredDescription' => ['p', 'featuredContent', false, null],
            'featuredButton' => ['a', 'featuredContent', false, 'button'],
            'featuredImageCol' => ['div', 'featuredWrapper', false, null],
            'featuredImage' => ['img', 'featuredImageCol', false, 'image'],
            'featuredLink' => ['a', 'featuredWrapper', true, null],
        ] + $grid + $button + ['sectionCta' => ['div', 'section', true, null], 'sectionCtaButton' => ['a', 'sectionCta', false, 'button']]);
});

it('styles every button, the link row\'s included, with the button profile, a style preset ref and the default button style, but the section CTA, whose pill is its own', function () {
    $expected = ['tag' => 'a', 'profile' => 'button', 'styleRef' => ['button-style', 'link-style'], 'defaultStyle' => true];

    expect(fl_entries()->node('cards', 'button'))->toMatchArray($expected)
        ->and(fl_entries()->node('featured', 'featuredButton'))->toMatchArray($expected)
        ->and(fl_entries()->node('cards', 'loadMore'))->toMatchArray($expected)
        ->and(fl_entries()->node('portfolio', 'loadMore'))->toMatchArray($expected)
        ->and(fl_entries()->node('featured', 'sectionCtaButton'))->toMatchArray(['defaultStyle' => false] + $expected)
        ->and(fl_entries()->node('featured', 'loadMore'))->toBeNull()
        ->and(fl_entries()->node('featured', 'loadMoreRow'))->toBeNull();
});

it('declares no toggle, and starts a new preset with the chip icon at its size, each card a positioned column that clips and its body filling it, its link over it hidden, the link row hidden at its margin and alignment, and the section CTA hidden with its pill and the focus ring of a button with no style preset in featured (P8)', function () {
    $icon = ['heading.chipIcon' => ['style' => ['imageWidth' => '3.5', 'imageHeight' => '3.5']]];
    // P15: a card's button and a link button are the inline flex rows their templates drew, a card the column that
    // clips its image, its body the part that fills it, so its button sits at its foot. A card is positioned, so its link
    // as a whole lies over it alone: laid over it, its corners the card's, the two-tone ring inside its edge, hidden.
    $row = ['containerDisplay' => 'inline', 'alignItems' => 'center'];
    $card = ['item' => ['style' => ['overflow' => 'hidden', 'position' => 'relative', 'containerDisplay' => 'flex', 'flexDirection' => 'column']], 'body' => ['style' => ['flexGrow' => 'fill']]];
    $link = ['style' => [
        'position' => 'absolute', 'insetAll' => '0', 'borderRadius' => 'inherit',
        'outlineWidth' => ['focus' => 'medium'], 'outlineInset' => ['focus' => 'medium'], 'outlineColor' => ['focus' => 'black'],
        'boxShadow' => ['focus' => 'inset_0px_0px_0px_4px_#ffffff'], 'outlineStyle' => ['focus' => 'solid'],
        'visibility' => 'hidden',
    ]];
    $button = ['button' => ['style' => $row + ['alignSelf' => 'left']], 'link' => $link];
    $loadMore = ['loadMoreRow' => ['style' => ['textAlign' => 'center', 'marginTop' => '10', 'visibility' => 'hidden']], 'loadMore' => ['style' => $row]];
    $pill = ['textStyle' => 'body-md', 'textSize' => 'text-sm', 'fontWeight' => 'semibold', 'textColor' => 'white', 'bgColor' => 'primary-500', 'paddingY' => '3', 'paddingX' => '8', ...$row, 'borderRadius' => 'full', ...fl_mf_ring()];
    // Portfolio lays its meta and title over the image.
    $overlay = [
        'item' => ['style' => ['overflow' => 'hidden', 'position' => 'relative', 'containerDisplay' => 'flex', 'flexDirection' => 'column']],
        'body' => ['style' => ['flexGrow' => 'fill']],
        'meta' => ['style' => ['position' => 'absolute', 'top' => '4', 'left' => '4']],
        'title' => ['style' => ['position' => 'absolute', 'right' => '0', 'bottom' => '0', 'left' => '0']],
    ];

    expect(fl_entries()->toggles())->toBe([])
        ->and(fl_entries()->initialSettings('cards'))->toBe(['nodes' => $icon + $card + $button + $loadMore])
        ->and(fl_entries()->initialSettings('portfolio'))->toBe(['nodes' => $icon + $overlay + $button + $loadMore])
        ->and(fl_entries()->initialSettings('featured'))->toBe(['nodes' => $icon + [
            'featuredWrapper' => ['style' => ['overflow' => 'hidden', 'position' => 'relative']],
            'featuredButton' => ['style' => $row + ['alignSelf' => 'left']],
            'featuredImageCol' => ['style' => ['position' => 'relative']],
            'featuredLink' => $link,
        ] + $card + $button + ['sectionCta' => ['style' => ['visibility' => 'hidden']], 'sectionCtaButton' => ['style' => $pill]]]);
});

it('reads the heading and the entries from the entry fields, and each item prop relative to one entry', function () {
    expect(fl_mf_prop_shape(fl_entries()))->toBe([
        'heading.chip' => ['text', 'fl_section_titles.fl_chip_field.fl_simpleLabel'],
        'heading.chipIcon' => ['asset', 'fl_section_titles.fl_chip_field.fl_image'],
        'heading.title' => ['richText', 'fl_section_titles.fl_title_field.fl_inline_text'],
        'heading.subtitle' => ['richText', 'fl_section_titles.fl_subtitle_field.fl_inline_text'],
        'heading.description' => ['richText', 'fl_section_titles.fl_description_field.fl_simple_rich_text'],
        'items' => ['entries', 'fl_entries_source'],
        'items.title' => ['text', 'title'],
        'items.url' => ['link', 'url'],
        'items.date' => ['custom', 'postDate'],
        'items.image' => ['asset', 'fl_image'],
        'items.description' => ['text', 'fl_excerpt'],
        'items.category' => ['text', 'fl_category'],
        'items.sectionName' => ['text', 'section.name'],
        'sectionCta' => ['link', 'fl_link'],
    ])
        ->and(fl_entries()->props()['items']['resolver'])->toBe('entries');
});

it('previews its placeholders, the items keyed by sub-prop name', function () {
    expect(fl_mf_placeholders(fl_entries()))->toBe([
        'heading.chip' => 'New',
        'heading.chipIcon' => ['glyph' => 'sparkle'],
        'heading.title' => 'Latest from the blog',
        'heading.subtitle' => 'Insights and updates',
        'heading.description' => 'A short description introducing this set of entries.',
        'items' => [
            ['title' => 'How we built our design system from scratch', 'description' => 'A deep dive into the decisions behind our component library and the lessons learned along the way.', 'date' => '2026-06-10', 'image' => ['picture' => 1, 'alt' => 'Entry image']],
            ['title' => 'The future of headless CMS in 2026', 'description' => 'Content architecture is evolving fast. Here\'s what every developer building with modern stacks needs to know.', 'date' => '2026-06-05', 'image' => ['picture' => 2, 'alt' => 'Entry image']],
            ['title' => 'Our approach to accessible UI components', 'description' => 'Accessibility isn\'t an afterthought — it\'s baked into every component we ship.', 'date' => '2026-05-28', 'image' => ['picture' => 3, 'alt' => 'Entry image']],
            ['title' => 'Building faster with Vite and Tailwind v4', 'description' => 'Our frontend pipeline now compiles in under 200ms. Here\'s the setup that got us there.', 'date' => '2026-05-15', 'image' => ['picture' => 4, 'alt' => 'Entry image']],
            ['title' => 'Why we chose Craft CMS for our clients', 'description' => 'After evaluating 7 CMSes, here\'s the real-world criteria that pushed us toward Craft.', 'date' => '2026-05-01', 'image' => ['picture' => 5, 'alt' => 'Entry image']],
            ['title' => 'API-first vs traditional CMS: a guide', 'description' => 'Not sure which architecture fits your project? We break down the trade-offs clearly.', 'date' => '2026-04-22', 'image' => ['picture' => 6, 'alt' => 'Entry image']],
        ],
        'items.url' => '#',
        'items.image' => ['picture' => 1, 'alt' => 'Entry image'],
        'items.category' => 'Mobile apps',
        'items.sectionName' => 'Blog',
        'sectionCta' => ['label' => 'View all resources', 'url' => '#'],
    ]);
});

it('repeats the items, three by default in the featured variant, and renders the button on the server', function () {
    expect(fl_entries()->editor())->toBe([
        'previewStates' => [],
        'repeat' => ['prop' => 'items', 'default' => 6, 'min' => 1, 'max' => 9],
        'variants' => ['featured' => ['repeat' => ['prop' => 'items', 'default' => 3, 'min' => 1, 'max' => 9]]],
        'serverNodes' => ['button'],
        'tabs' => false,
        'active' => [],
        'states' => [],
    ]);
});

it('has no samples and no background nodes', function () {
    expect(fl_entries()->samples())->toBe([]);
    foreach (fl_entries()->variantNames() as $variant) {
        expect(array_filter(array_column(fl_entries()->nodes($variant), 'background')))->toBe([])
            ->and(array_filter(array_column(fl_entries()->nodes($variant), 'sample')))->toBe([]);
    }
});

it('canonicalizes empty settings to empty sections', function () {
    foreach (fl_entries()->variantNames() as $variant) {
        expect(SettingsValidator::canonicalize(fl_entries(), $variant, [], fl_mf_registry()))->toBe([
            'nodes' => [], 'toggles' => [], 'options' => [], 'refs' => [], 'samples' => [],
        ]);
    }
});
