<?php

use celo4ever\fieldslibrary\templates\LinkCheck;
use celo4ever\fieldslibrary\templates\LinkLock;
use celo4ever\fieldslibrary\templates\Template;
use celo4ever\fieldslibrary\templates\TemplateSlots;

// What a linked page must be, and the lock on its values (docs/specs/PAGE-TEMPLATES.md §4.6, decision 2).

const FL_LCK_TEMPLATE = '77777777-7777-4777-8777-777777777777';
const FL_LCK_S1 = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaa1';
const FL_LCK_S2 = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaa2';
const FL_LCK_HERO = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbb1';
const FL_LCK_CTA = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbb2';
const FL_LCK_PRESET = '11111111-1111-4111-8111-111111111111';

// Pre:  none
// Post: returns a template: Section 1 holding a Hero, Section 2 holding a CTA
function fl_lck_template(): Template
{
    return new Template(FL_LCK_TEMPLATE, 'home', 'Home', 1, [
        ['id' => FL_LCK_S1, 'preset' => FL_LCK_PRESET, 'modules' => [['id' => FL_LCK_HERO, 'component' => 'hero', 'preset' => FL_LCK_PRESET]]],
        ['id' => FL_LCK_S2, 'preset' => FL_LCK_PRESET, 'modules' => [['id' => FL_LCK_CTA, 'component' => 'cta', 'preset' => FL_LCK_PRESET]]],
    ]);
}

// Pre:  none
// Post: returns the page structure that fills fl_lck_template() exactly
function fl_lck_page(): array
{
    $ref = static fn (string $slot): string => TemplateSlots::ref(FL_LCK_TEMPLATE, $slot);

    return [
        ['value' => $ref(FL_LCK_S1), 'modules' => [['component' => 'hero', 'value' => $ref(FL_LCK_HERO)]]],
        ['value' => $ref(FL_LCK_S2), 'modules' => [['component' => 'cta', 'value' => $ref(FL_LCK_CTA)]]],
    ];
}

it('accepts a page that fills the template\'s slots in order', function () {
    expect(LinkCheck::problems(fl_lck_template(), fl_lck_page()))->toBe([]);
});

it('names what a page changed: a Section added, a block added, moved, swapped for another component, or on another slot', function () {
    $template = fl_lck_template();
    $page = fl_lck_page();
    $added = $page;
    $added[] = ['value' => null, 'modules' => []];
    $block = $page;
    $block[0]['modules'][] = ['component' => 'cta', 'value' => null];
    $swapped = $page;
    $swapped[1]['modules'][0]['component'] = 'hero';
    $moved = [$page[1], $page[0]];
    $preset = $page;
    $preset[0]['modules'][0]['value'] = FL_LCK_PRESET;

    expect(LinkCheck::problems($template, $added))->toBe(['it has 3 Sections where the template has 2'])
        ->and(LinkCheck::problems($template, $block))->toBe(['Section 1 has 2 blocks where the template has 1'])
        ->and(LinkCheck::problems($template, $swapped))->toBe(['block 1 of Section 2 is not the template\'s cta'])
        ->and(LinkCheck::problems($template, $moved))->toHaveCount(4)
        ->and(LinkCheck::problems($template, $preset))->toBe(['block 1 of Section 1 does not fill the template\'s block 1']);
});

it('tells the template\'s shape apart from its presets, and a free page of that shape', function () {
    $template = fl_lck_template();
    $represet = new Template(FL_LCK_TEMPLATE, 'home', 'Home', 1, array_map(static fn (array $s): array => ['preset' => '22222222-2222-4222-8222-222222222222'] + $s, $template->sections));
    $free = [
        ['value' => FL_LCK_PRESET, 'modules' => [['component' => 'hero', 'value' => FL_LCK_PRESET]]],
        ['value' => null, 'modules' => [['component' => 'cta', 'value' => null]]],
    ];

    expect(LinkCheck::shape($represet))->toBe(LinkCheck::shape($template))
        ->and(LinkCheck::shape($template))->toBe([[FL_LCK_S1, [[FL_LCK_HERO, 'hero']]], [FL_LCK_S2, [[FL_LCK_CTA, 'cta']]]])
        ->and(LinkCheck::fits($template, $free))->toBeTrue()
        ->and(LinkCheck::fits($template, [$free[1], $free[0]]))->toBeFalse()
        ->and(LinkCheck::fits($template, [$free[0]]))->toBeFalse();
});

it('keeps a stored slot value whatever a request sends, refuses one set by hand, and opens for a page action or a copy', function () {
    $slot = TemplateSlots::ref(FL_LCK_TEMPLATE, FL_LCK_HERO);

    expect(LinkLock::presetValue(FL_LCK_PRESET, $slot, false))->toBe($slot)
        ->and(LinkLock::presetValue(null, $slot, false))->toBe($slot)
        ->and(LinkLock::presetValue($slot, FL_LCK_PRESET, false))->toBe(FL_LCK_PRESET)
        ->and(LinkLock::presetValue($slot, null, false))->toBeNull()
        ->and(LinkLock::presetValue(FL_LCK_PRESET, null, false))->toBe(FL_LCK_PRESET)
        ->and(LinkLock::presetValue($slot, null, true))->toBe($slot)
        ->and(LinkLock::during(static fn (): mixed => LinkLock::presetValue(FL_LCK_PRESET, $slot, false)))->toBe(FL_LCK_PRESET)
        ->and(LinkLock::acting())->toBeFalse()
        ->and(LinkLock::templateValue(null, FL_LCK_TEMPLATE, false))->toBe(FL_LCK_TEMPLATE)
        ->and(LinkLock::templateValue(FL_LCK_TEMPLATE, null, false))->toBeNull()
        ->and(LinkLock::templateValue(FL_LCK_TEMPLATE, null, true))->toBe(FL_LCK_TEMPLATE);
});

it('closes the lock again when a page action fails', function () {
    expect(static fn () => LinkLock::during(static function (): never {
        throw new RuntimeException('boom');
    }))->toThrow(RuntimeException::class)
        ->and(LinkLock::acting())->toBeFalse();
});

it('refuses deleting a template pages follow, and a change of its slots its pages cannot take, but lets slots and presets change otherwise', function () {
    require_once __DIR__ . '/support.php';
    $asked = [];
    $refusal = static function (\celo4ever\fieldslibrary\templates\Template $old, \celo4ever\fieldslibrary\templates\Template $new) use (&$asked): ?string {
        $asked[] = count($new->sections);

        return count($new->sections) > 2 ? 'Save or discard the drafts of: Home first.' : null;
    };
    [$manager] = fl_tpl_manager(true, ['00000001-0000-4000-8000-000000000001' => ['Home', 'About']], $refusal);
    $saved = $manager->save(fl_tpl_body())->data;
    $presetChanged = fl_tpl_body(['uid' => $saved->uid]);
    $presetChanged['sections'][0]['modules'][0]['preset'] = FL_TPL_HERO;
    $presetChanged['sections'][0]['preset'] = FL_TPL_POPUP;
    $slotAdded = fl_tpl_body(['uid' => $saved->uid]);
    $slotAdded['sections'][] = ['id' => 'cccccccc-cccc-4ccc-8ccc-cccccccccccc', 'preset' => FL_TPL_SECTION, 'modules' => []];
    $twoAdded = $slotAdded;
    $twoAdded['sections'][] = ['id' => 'dddddddd-dddd-4ddd-8ddd-dddddddddddd', 'preset' => FL_TPL_SECTION, 'modules' => []];
    $presets = $manager->save($presetChanged);
    $added = $manager->save($slotAdded);
    $refused = $manager->save($twoAdded);
    $deleted = $manager->delete($saved->uid);

    expect($presets->ok)->toBeTrue()
        ->and($asked)->toBe([2, 3])
        ->and($added->ok)->toBeTrue()
        ->and($refused->ok)->toBeFalse()
        ->and($refused->errors[0]['code'])->toBe('in_use')
        ->and($refused->errors[0]['path'])->toBe('sections')
        ->and($refused->errors[0]['message'])->toBe('Save or discard the drafts of: Home first.')
        ->and($deleted->ok)->toBeFalse()
        ->and($deleted->errors[0]['code'])->toBe('in_use')
        ->and($manager->byUid($saved->uid))->not->toBeNull();
});

it('saves a free page as a template body: one slot per Section and block, each on the preset it draws now', function () {
    $free = [
        ['value' => FL_LCK_PRESET, 'modules' => [['component' => 'hero', 'value' => null]]],
        ['value' => '', 'modules' => [['component' => 'cta', 'value' => '22222222-2222-4222-8222-222222222222']]],
    ];
    $defaults = ['section' => '33333333-3333-4333-8333-333333333333', 'hero' => '44444444-4444-4444-8444-444444444444'];
    $body = \celo4ever\fieldslibrary\templates\TemplateFromPage::body('Home page', $free, static fn (string $component): ?string => $defaults[$component] ?? null, ['home-page']);

    expect($body)->toBe([
        'handle' => 'home-page-2',
        'name' => 'Home page',
        'sections' => [
            ['preset' => FL_LCK_PRESET, 'modules' => [['component' => 'hero', 'preset' => '44444444-4444-4444-8444-444444444444']]],
            ['preset' => '33333333-3333-4333-8333-333333333333', 'modules' => [['component' => 'cta', 'preset' => '22222222-2222-4222-8222-222222222222']]],
        ],
    ]);
});

it('leaves a page\'s disabled Sections and blocks out of a template made from it, and counts them', function () {
    $page = [
        ['value' => FL_LCK_PRESET, 'enabled' => true, 'modules' => [
            ['component' => 'hero', 'value' => null, 'enabled' => true],
            ['component' => 'faqs', 'value' => null, 'enabled' => false],
        ]],
        ['value' => FL_LCK_PRESET, 'enabled' => false, 'modules' => [['component' => 'pricing', 'value' => null, 'enabled' => true]]],
        ['value' => '', 'enabled' => true, 'modules' => [['component' => 'cta', 'value' => null, 'enabled' => true]]],
    ];
    $defaults = ['section' => '33333333-3333-4333-8333-333333333333', 'hero' => '44444444-4444-4444-8444-444444444444', 'cta' => '55555555-5555-4555-8555-555555555555'];
    $body = \celo4ever\fieldslibrary\templates\TemplateFromPage::body('Home page', $page, static fn (string $component): ?string => $defaults[$component] ?? null, []);

    expect($body['sections'])->toBe([
        ['preset' => FL_LCK_PRESET, 'modules' => [['component' => 'hero', 'preset' => '44444444-4444-4444-8444-444444444444']]],
        ['preset' => '33333333-3333-4333-8333-333333333333', 'modules' => [['component' => 'cta', 'preset' => '55555555-5555-4555-8555-555555555555']]],
    ])
        ->and(\celo4ever\fieldslibrary\templates\TemplateFromPage::hidden($page))->toBe(2)
        ->and(\celo4ever\fieldslibrary\templates\TemplateFromPage::hidden(fl_lck_page()))->toBe(0);
});

it('writes each template at its own path, where its Project Config handler listens, and removes it there', function () {
    [$manager, $store] = fl_tpl_manager();
    $first = $manager->save(fl_tpl_body())->data;
    $second = $manager->save(['handle' => 'about', 'name' => 'About'] + fl_tpl_body())->data;
    $manager->delete($first->uid);

    $pattern = '/^' . str_replace('\{uid\}', '[0-9a-f-]{36}', preg_quote(\celo4ever\fieldslibrary\services\PageLinks::HANDLER_PATH, '/')) . '$/';
    expect(array_map(static fn (array $write): string => $write[0] . ' ' . $write[1], $store->writes))->toBe([
        'set ' . $first->path(),
        'set ' . $second->path(),
        'remove ' . $first->path(),
    ])
        ->and(preg_match($pattern, $first->path()))->toBe(1)
        ->and(array_keys($store->get(\celo4ever\fieldslibrary\templates\Template::CONFIG_ROOT)))->toBe([$second->uid]);
});
