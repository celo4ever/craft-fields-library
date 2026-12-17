<?php

use celo4ever\fieldslibrary\brand\BrandCss;
use celo4ever\fieldslibrary\brand\BrandGrounds;
use celo4ever\fieldslibrary\brand\BrandModel;

// Text colours that follow the background they sit on. The colour each ink takes on each Background tone is the
// Brand's (brand\BrandGrounds, P15), which writes it as --fl-ground-<tone>-<ink>; resources/css/grounds.css says which
// of those variables each ink token reads: the page's in :root, a tone's in its utility, which also gives a band's texts
// their colour.

// The colours resources/css/grounds.css set until 2.19.0, tone => ink => CSS value: the default Brand writes them.
const FL_GC_2_18 = [
    'page' => [
        'ink-strong' => 'var(--fl-neutral-900)', 'ink' => 'var(--fl-neutral-800)', 'ink-body' => 'var(--fl-neutral-700)',
        'ink-soft' => 'var(--fl-neutral-600)', 'ink-muted' => 'var(--fl-neutral-500)', 'ink-accent' => 'var(--fl-primary-500)',
        'ink-accent-strong' => 'var(--fl-primary-600)', 'ink-surface' => 'var(--fl-neutral-50)', 'ink-surface-accent' => 'var(--fl-primary-50)',
    ],
    'tinted' => [
        'ink-strong' => 'var(--fl-neutral-900)', 'ink' => 'var(--fl-neutral-800)', 'ink-body' => 'var(--fl-neutral-800)',
        'ink-soft' => 'var(--fl-neutral-700)', 'ink-muted' => 'var(--fl-neutral-600)', 'ink-accent' => 'var(--fl-primary-600)',
        'ink-accent-strong' => 'var(--fl-primary-700)', 'ink-surface' => 'var(--fl-neutral-200)', 'ink-surface-accent' => 'var(--fl-primary-100)',
    ],
    'dark' => [
        'ink-strong' => 'white', 'ink' => 'var(--fl-neutral-50)', 'ink-body' => 'var(--fl-neutral-100)',
        'ink-soft' => 'var(--fl-neutral-200)', 'ink-muted' => 'var(--fl-neutral-300)', 'ink-accent' => 'var(--fl-primary-300)',
        'ink-accent-strong' => 'var(--fl-primary-200)', 'ink-surface' => 'color-mix(in srgb, white 10%, transparent)',
        'ink-surface-accent' => 'color-mix(in srgb, var(--fl-primary-300) 20%, transparent)',
    ],
    'brand' => [
        'ink-strong' => 'white', 'ink' => 'white', 'ink-body' => 'var(--fl-primary-50)',
        'ink-soft' => 'var(--fl-primary-50)', 'ink-muted' => 'var(--fl-primary-100)', 'ink-accent' => 'white',
        'ink-accent-strong' => 'var(--fl-primary-50)', 'ink-surface' => 'color-mix(in srgb, white 12%, transparent)',
        'ink-surface-accent' => 'color-mix(in srgb, white 20%, transparent)',
    ],
];

// Pre:  none
// Post: returns the file's content
function fl_gc_css(): string
{
    return (string) file_get_contents(dirname(__DIR__, 2) . '/resources/css/grounds.css');
}

// Pre:  $selector opens a rule of the file
// Post: returns that rule's declarations, property => value
function fl_gc_rule(string $selector): array
{
    preg_match('/' . preg_quote($selector, '/') . ' \{\n(.*?)\n\}/s', fl_gc_css(), $m);
    preg_match_all('/^\s+((?:--)?[a-z][a-z0-9-]*): (.+);$/m', $m[1] ?? '', $d, PREG_SET_ORDER);

    return array_column($d, 2, 1);
}

// Pre:  $tone is one of BrandGrounds::TONES
// Post: returns '--fl-<ink>' => 'var(--fl-ground-<tone>-<ink>)' for every ink, in order
function fl_gc_reads(string $tone): array
{
    $reads = [];
    foreach (BrandGrounds::INKS as $ink) {
        $reads["--fl-{$ink}"] = "var(--fl-ground-{$tone}-{$ink})";
    }

    return $reads;
}

it('gives each ink token the page tone\'s colour, on the page', function () {
    expect(fl_gc_rule(':root'))->toBe(fl_gc_reads('page'));
});

it('sets every ink token and the colour its texts inherit in each band\'s tone', function (string $tone) {
    expect(fl_gc_rule("@utility fl-ground-{$tone}"))->toBe(fl_gc_reads($tone) + ['color' => 'var(--fl-ink)']);
})->with(['tinted', 'dark', 'brand']);

it('brings the ink tokens back to the page\'s in the page tone, and leaves the inherited colour to the parent, as on the page', function () {
    expect(fl_gc_rule('@utility fl-ground-page'))->toBe(fl_gc_rule(':root'));
});

it('puts every tone in the build', function () {
    expect(fl_gc_css())->toContain('@source inline("fl-ground-{page,tinted,dark,brand}");');
});

it('writes, in the default Brand, the colours the stylesheet set until 2.19.0, white as its keyword variable', function () {
    $written = [];
    foreach (BrandGrounds::declarations(BrandModel::defaults()) as $name => $value) {
        preg_match('/^--fl-ground-(page|tinted|dark|brand)-(.+)$/', $name, $m);
        // --fl-white is #ffffff, CSS's white.
        $written[$m[1]][$m[2]] = str_replace('var(--fl-white)', 'white', $value);
    }

    expect($written)->toBe(FL_GC_2_18)
        ->and(BrandCss::rootCss(BrandModel::defaults()))->toContain('  --fl-ground-dark-ink-surface: color-mix(in srgb, var(--fl-white) 10%, transparent);');
});

// Pre:  $model is a model
// Post: returns tone => ink => the colour --fl-ground-<tone>-<ink> draws, read from the Brand CSS's own declarations: the
//       variable's value, with a color-mix()'s share as its alpha byte
function fl_gc_drawn(array $model): array
{
    $vars = [];
    foreach (BrandCss::sections($model) as [, $values]) {
        $vars += $values;
    }
    $drawn = [];
    foreach (BrandGrounds::declarations($model) as $name => $value) {
        preg_match('/^--fl-ground-(page|tinted|dark|brand)-(.+)$/', $name, $m);
        preg_match('/^(?:color-mix\(in srgb, )?var\((--fl-[\w-]+)\)(?: (\d+)%, transparent\))?$/', $value, $v);
        $drawn[$m[1]][$m[2]] = strtolower($vars[$v[1]]) . (isset($v[2]) ? sprintf('%02x', (int) round(((int) $v[2]) * 255 / 100)) : '');
    }

    return $drawn;
}

// Pre:  $grounds is a stored grounds map; $secondary whether the secondary group is on
// Post: returns the default Brand with them
function fl_gc_model(array $grounds, bool $secondary = true): array
{
    $model = BrandModel::defaults();
    $model['grounds'] = BrandGrounds::read($grounds);
    foreach ($model['colorGroups'] as $i => $group) {
        if ($group['slug'] === 'secondary') {
            $model['colorGroups'][$i]['enabled'] = $secondary;
        }
    }

    return $model;
}

it('gives each ink the colour its declaration draws, so a tool that needs the colour reads what the CSS paints', function (array $grounds, bool $secondary) {
    $model = fl_gc_model($grounds, $secondary);

    expect(BrandGrounds::colours($model))->toBe(fl_gc_drawn($model))
        ->and(array_keys(BrandGrounds::colours($model)))->toBe(BrandGrounds::TONES)
        ->and(array_keys(BrandGrounds::colours($model)['dark']))->toBe(BrandGrounds::INKS);
})->with([
    'the default Brand' => [[], true],
    'inks it changes, one translucent' => [['dark' => ['ink-accent' => 'primary-200', 'ink-surface' => 'black/40'], 'brand' => ['ink-body' => 'secondary-100']], true],
    'an ink on a group that is off' => [['page' => ['ink-accent' => 'secondary-500']], false],
]);

it('writes a translucent ink with its alpha, and a colour the CSS does not draw as its default\'s', function () {
    $defaults = BrandModel::activeColors(BrandModel::defaults());
    $colours = BrandGrounds::colours(fl_gc_model(['page' => ['ink-accent' => 'secondary-500'], 'dark' => ['ink-surface' => 'white/12']], false));

    expect($colours['dark']['ink-surface'])->toBe('#ffffff1f')
        ->and($colours['brand']['ink-surface-accent'])->toBe('#ffffff33')
        ->and($colours['page']['ink-accent'])->toBe(strtolower($defaults['primary-500']))
        ->and($colours['dark']['ink-strong'])->toBe('#ffffff');
});
