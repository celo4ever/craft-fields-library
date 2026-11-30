<?php

use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\templates\TemplateManager;
use celo4ever\fieldslibrary\tests\Presets\Support\InMemoryConfigStore;

// Page templates' fixtures (docs/specs/PAGE-TEMPLATES.md §4.1): a Section preset, a popup Section preset, a Hero preset
// and a Nav preset, and the engines of their components.

const FL_TPL_SECTION = '11111111-1111-4111-8111-111111111111';
const FL_TPL_POPUP = '22222222-2222-4222-8222-222222222222';
const FL_TPL_HERO = '33333333-3333-4333-8333-333333333333';
const FL_TPL_NAV = '44444444-4444-4444-8444-444444444444';
const FL_TPL_SLOT_A = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
const FL_TPL_SLOT_B = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';

// Pre:  none
// Post: returns uid => Preset of the four fixture presets
function fl_tpl_presets(): array
{
    $preset = static fn (string $uid, string $component, string $variant, string $handle): Preset => new Preset($uid, $component, $variant, $handle, ucfirst($handle), 1, []);

    return [
        FL_TPL_SECTION => $preset(FL_TPL_SECTION, 'section', 'default', 'vertical-default'),
        FL_TPL_POPUP => $preset(FL_TPL_POPUP, 'section', 'popup', 'popup-centered'),
        FL_TPL_HERO => $preset(FL_TPL_HERO, 'hero', 'default', 'split'),
        FL_TPL_NAV => $preset(FL_TPL_NAV, 'nav', 'default', 'links-right'),
    ];
}

// Pre:  none
// Post: returns a valid template body: one Section on FL_TPL_SECTION holding a Hero on FL_TPL_HERO, merged with $over
function fl_tpl_body(array $over = []): array
{
    return $over + [
        'handle' => 'home',
        'name' => 'Home',
        'sections' => [
            ['id' => FL_TPL_SLOT_A, 'preset' => FL_TPL_SECTION, 'modules' => [
                ['id' => FL_TPL_SLOT_B, 'component' => 'hero', 'preset' => FL_TPL_HERO],
            ]],
        ],
    ];
}

// Pre:  none
// Post: returns [manager, store] over an in-memory Project Config and the fixture presets; $canEdit says whether
//       admin changes are allowed; new uids are 'uid-1', 'uid-2'… in order; $linked maps a template uid => the titles
//       of the pages that follow it; $refusal(old, new) answers the change refusal port (none by default)
function fl_tpl_manager(bool $canEdit = true, array $linked = [], ?\Closure $refusal = null): array
{
    $store = new InMemoryConfigStore();
    $presets = fl_tpl_presets();
    $engines = ['section' => 'sections', 'hero' => 'modules', 'key-figures' => 'modules', 'nav' => null];
    $n = 0;
    $manager = new TemplateManager(
        $store,
        static fn (): bool => $canEdit,
        static fn (string $uid): ?Preset => $presets[$uid] ?? null,
        static fn (string $component): ?string => array_key_exists($component, $engines) ? ($engines[$component] ?? '') : null,
        static function () use (&$n): string {
            $n++;

            return sprintf('%08d-0000-4000-8000-%012d', $n, $n);
        },
        static fn (string $uid): array => $linked[$uid] ?? [],
        $refusal,
    );

    return [$manager, $store];
}
