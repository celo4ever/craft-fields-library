<?php

use celo4ever\fieldslibrary\manifest\ComponentDefinition;
use celo4ever\fieldslibrary\manifest\SettingsValidator;

require_once dirname(__DIR__) . '/support.php';

// The Testimonials card manifest (docs/specs/P2-CONTRACTS.md §1, §5): a style preset with three variant trees,
// props read relative to one testimonial, placeholders, repeat config and the avatar sample. The shared
// checks of every component live in AllComponentsTest.php; this file pins the card-specific decisions.

// Pre:  none
// Post: returns the loaded Testimonials card definition
function fl_tcard(): ComponentDefinition
{
    return fl_mf_library()->get('testimonials-card');
}

// Pre:  $variant is a Testimonials card variant
// Post: returns node id => [tag, parent, fragment, sample] in pre-order
function fl_tcard_shape(string $variant): array
{
    return array_map(
        static fn (array $n): array => [$n['tag'], $n['parent'], $n['fragment'], $n['sample']],
        array_column(fl_tcard()->nodes($variant), null, 'id'),
    );
}

it('identifies the card as a style preset with no entry type of its own', function () {
    $card = fl_tcard();

    expect([$card->handle(), $card->name(), $card->category(), $card->icon(), $card->settingsVersion()])->toBe(['testimonials-card', 'Testimonials card', 'styles', 'testimonials-card', 1])
        ->and($card->craft())->toBe(['entryType' => null, 'engine' => null, 'presetField' => 'fl_testimonials_card', 'global' => null])
        ->and($card->variantNames())->toBe(['dark', 'light', 'gradient']);
});

it('has the trees of the three card variants', function () {
    expect(fl_tcard_shape('dark'))->toBe([
        'card' => ['div', null, null, null],
        'role' => ['p', 'card', null, null],
        'text' => ['div', 'card', null, null],
        'name' => ['p', 'card', null, null],
    ])
        ->and(fl_tcard_shape('light'))->toBe([
            'card' => ['div', null, null, null],
            'stars' => ['div', 'card', null, null],
            'star' => ['svg', 'stars', null, null],
            'text' => ['div', 'card', null, null],
            'authorRow' => ['div', 'card', null, null],
            'avatar' => ['img', 'authorRow', 'image', 'avatar'],
            'name' => ['p', 'authorRow', null, null],
        ])
        ->and(fl_tcard_shape('gradient'))->toBe([
            'card' => ['div', null, null, null],
            'quote' => ['div', 'card', null, null],
            'quoteIcon' => ['svg', 'quote', null, null],
            'text' => ['div', 'card', null, null],
            'authorRow' => ['div', 'card', null, null],
            'avatar' => ['img', 'authorRow', 'image', 'avatar'],
            'author' => ['div', 'authorRow', null, null],
            'name' => ['p', 'author', null, null],
            'company' => ['p', 'author', null, null],
        ]);
});

it('has no toggles, options or refs, starts no node hidden, and starts the stars and the quote mark as they always drew', function () {
    expect(fl_tcard()->toggles())->toBe([])
        ->and(fl_tcard()->options())->toBe([])
        ->and(fl_tcard()->refs())->toBe([])
        ->and(fl_tcard()->initialSettings('dark'))->toBe([])
        ->and(fl_tcard()->initialSettings('light'))->toBe(['nodes' => [
            'stars' => ['style' => ['containerDisplay' => 'flex', 'gap' => '1']],
            'star' => ['style' => ['imageWidth' => '3.5', 'imageHeight' => '3.5']],
        ]])
        ->and(fl_tcard()->initialSettings('gradient'))->toBe(['nodes' => [
            'quoteIcon' => ['style' => ['imageWidth' => '20px', 'imageHeight' => '18px', 'opacity' => '70', 'svgFill' => 'white']],
        ]]);
});

it('reads its props relative to one testimonial, the company from fl_company', function () {
    expect(fl_mf_prop_shape(fl_tcard()))->toBe([
        'items' => ['blocks', null],
        'items.text' => ['richText', 'fl_simple_rich_text'],
        'items.name' => ['text', 'fl_name'],
        'items.role' => ['text', 'fl_role'],
        'items.stars' => ['custom', 'fl_star_rating'],
        'items.avatar' => ['asset', 'fl_image'],
        'items.company' => ['text', 'fl_company'],
    ]);
});

it('previews its placeholders, the sub-props those of the first item, and repeats the items', function () {
    $first = ['name' => 'Sarah K.', 'role' => 'Product Designer', 'text' => 'Absolutely love the clean design and attention to detail. Made our onboarding 10x easier.', 'stars' => 5, 'company' => 'Northpeak'];

    expect(fl_mf_placeholders(fl_tcard()))->toBe([
        'items' => [
            $first,
            ['name' => 'James L.', 'role' => 'Engineering Lead', 'text' => 'The API is incredibly well documented. Saved us weeks of integration time.', 'stars' => 4, 'company' => 'Fieldnote'],
            ['name' => 'Maria T.', 'role' => 'CEO', 'text' => 'This has become our go-to solution. The team is responsive and the product keeps getting better.', 'stars' => 5, 'company' => 'Oakline Studio'],
        ],
        'items.text' => $first['text'],
        'items.name' => $first['name'],
        'items.role' => $first['role'],
        'items.stars' => $first['stars'],
        'items.company' => $first['company'],
    ])
        ->and(fl_tcard()->editor()['repeat'])->toBe(['prop' => 'items', 'default' => 3, 'min' => 1, 'max' => 6]);
});

it('previews the avatar with the avatar sample, and has no background nodes', function () {
    expect(fl_tcard()->samples())->toBe(['avatar' => ['label' => 'Avatar', 'kind' => 'asset']])
        ->and(fl_tcard()->props()['items.avatar'])->toMatchArray(['placeholder' => null, 'sample' => 'avatar']);
    foreach (['dark', 'light', 'gradient'] as $variant) {
        expect(array_filter(array_column(fl_tcard()->nodes($variant), 'background')))->toBe([]);
    }
});

it('canonicalizes empty settings', function () {
    foreach (fl_tcard()->variantNames() as $variant) {
        expect(SettingsValidator::canonicalize(fl_tcard(), $variant, [], fl_mf_registry()))->toBe([
            'nodes' => [], 'toggles' => [], 'options' => [], 'refs' => [], 'samples' => [],
        ]);
    }
});
