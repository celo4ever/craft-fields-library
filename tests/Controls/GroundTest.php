<?php

use celo4ever\fieldslibrary\controls\RegistryBuilder;
use celo4ever\fieldslibrary\controls\TokenSets;

// The colours that follow the background (resources/css/grounds.css) in the registry: the ink tokens in every colour
// group, and the Background tone of a box, which sets them for everything inside it.

// Pre:  none
// Post: returns the registry built with the default token sets, as an array
function fl_gt_registry(): array
{
    $sources = RegistryBuilder::loadSources(dirname(__DIR__, 2) . '/src/controls');

    return RegistryBuilder::build($sources, TokenSets::defaults())->toArray();
}

it('offers the ink tokens in the colour groups, each reading its variable, and the surfaces only as backgrounds', function () {
    $registry = fl_gt_registry();
    $classes = static fn (string $group): array => array_column($registry['groups'][$group]['values'], 'class', 'value');

    expect($classes('textColor'))->toMatchArray(['ink' => 'text-[var(--fl-ink)]', 'ink-strong' => 'text-[var(--fl-ink-strong)]', 'ink-accent-strong' => 'text-[var(--fl-ink-accent-strong)]'])
        ->and($classes('borderColor'))->toMatchArray(['ink-accent' => 'border-[var(--fl-ink-accent)]'])
        ->and($classes('textDecorationColor'))->toMatchArray(['ink-muted' => 'decoration-[var(--fl-ink-muted)]'])
        ->and($classes('bgColor'))->toMatchArray(['ink-strong' => 'bg-[var(--fl-ink-strong)]', 'ink-surface' => 'bg-[var(--fl-ink-surface)]', 'ink-surface-accent' => 'bg-[var(--fl-ink-surface-accent)]'])
        ->and($classes('textColor'))->not->toHaveKey('ink-surface');
});

it('gives every box a Background tone of page, tinted, dark or brand, for all breakpoints at once', function () {
    $registry = fl_gt_registry();
    $ground = $registry['groups']['ground'];
    $toned = array_keys(array_filter($registry['profiles'], static fn (array $groups): bool => in_array('ground', $groups, true)));

    expect(array_column($ground['values'], 'class', 'value'))->toBe(['page' => 'fl-ground-page', 'tinted' => 'fl-ground-tinted', 'dark' => 'fl-ground-dark', 'brand' => 'fl-ground-brand'])
        ->and($ground['responsive'])->toBeFalse()
        ->and($ground['states'])->toBe([])
        ->and($toned)->toContain('tag:section', 'tag:div', 'tag:article', 'tag:span', 'tag:footer', 'tag:nav')
        ->and(array_values(array_intersect($toned, ['tag:h2', 'tag:p', 'button', 'link', 'carousel:dot'])))->toBe([]);
});

it('names the ink tokens for the editor and shows each in the colour the Brand\'s page tone gives it', function () {
    $sources = RegistryBuilder::loadSources(dirname(__DIR__, 2) . '/src/controls');
    $values = RegistryBuilder::build($sources, TokenSets::defaults())->display()['values'];

    expect($values['textColor']['ink'])->toMatchArray(['label' => 'Text', 'swatch' => 'var(--fl-ground-page-ink)'])
        ->and($values['textColor']['ink-accent'])->toMatchArray(['label' => 'Accent', 'swatch' => 'var(--fl-ground-page-ink-accent)'])
        ->and($values['bgColor']['ink-surface'])->toMatchArray(['label' => 'Surface', 'swatch' => 'var(--fl-ground-page-ink-surface)'])
        ->and($values['ground']['dark']['label'])->toBe('Dark');
});
