<?php

use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\figma\styles\StyleLooks;
use celo4ever\fieldslibrary\figma\styles\StylePresetBuilder;
use celo4ever\fieldslibrary\figma\translate\Mapping;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\presets\PresetManager;
use celo4ever\fieldslibrary\tests\Presets\Support\Harness;

// figma/keyboard-looks (#400): a button or link style figma/styles imported before an import gave styles their
// keyboard looks takes the ones it lacks, and every value the site stored stays where it is.

/**
 * @pre none
 * @post Returns the uid of the button style these tests import.
 */
function fl_sl_uid(): string
{
    return 'a1b2c3d4-0000-4000-8000-000000000400';
}

/**
 * @pre none
 * @post Returns the button's style an import made before 1.11.0: a hover look and no keyboard look.
 */
function fl_sl_old(): array
{
    return ['bgColor' => ['base' => 'black', 'hover' => 'ink'], 'textColor' => 'white'];
}

/**
 * @pre $style is a registry style of button-style's button node.
 * @post Returns a figma/styles file holding one button style whose button has $style.
 */
function fl_sl_payload(array $style): array
{
    return ['keepEdited' => true, 'presets' => [
        ['uid' => fl_sl_uid(), 'component' => 'button-style', 'variant' => 'default', 'handle' => 'primary', 'name' => 'Button · Primary', 'settings' => ['nodes' => ['button' => ['style' => $style]]]],
    ]];
}

/**
 * @pre none
 * @post Returns a map.json naming each of $uids as a button style of one Figma file.
 */
function fl_sl_map(string ...$uids): Mapping
{
    $components = [];
    foreach ($uids as $n => $uid) {
        $components["aBO6tKTGKPyZFnKAWRG9Vn/Button|Style={$n}"] = ['component' => 'button-style', 'preset' => $uid, 'name' => "Button {$n}", 'status' => 'proposed'];
    }

    return new Mapping(['schema' => Mapping::SCHEMA, 'components' => $components]);
}

/**
 * @pre the harness stores the button style.
 * @post Returns it.
 */
function fl_sl_stored(Harness $h): Preset
{
    return $h->manager()->byUid(fl_sl_uid());
}

/**
 * @pre $nodes are a preset's nodes.
 * @post Returns each value they hold as 'node.group.state key' => value, a plain value under 'base', sorted by key.
 */
function fl_sl_values(array $nodes): array
{
    $values = [];
    foreach ($nodes as $id => $node) {
        foreach ($node['style'] ?? [] as $group => $value) {
            foreach (is_array($value) ? $value : ['base' => $value] as $key => $at) {
                $values["{$id}.{$group}.{$key}"] = $at;
            }
        }
    }
    ksort($values);

    return $values;
}

/**
 * @pre the harness stores the button style; $style is a registry style of its button node.
 * @post Saves the button style's button with $style, as the editor does.
 */
function fl_sl_edit(Harness $h, array $style): void
{
    $preset = fl_sl_stored($h);
    $h->manager()->save($preset->with(['settings' => ['nodes' => ['button' => ['style' => $style]]] + $preset->settings]), 'Edit in the editor');
}

it('gives an edited style only the looks it lacks, and keeps every value the site set', function () {
    $h = Harness::real();
    $h->manager()->import(fl_sl_payload(fl_sl_old()));
    fl_sl_edit($h, ['textColor' => 'ink', 'outlineColor' => ['focus' => 'black'], 'scale' => ['pressed' => '95']] + fl_sl_old());
    $edited = fl_sl_stored($h);
    $run = StyleLooks::run($h->manager(), fl_sl_map(fl_sl_uid()), false);
    $after = fl_sl_stored($h);
    $before = fl_sl_values($edited->settings['nodes']);
    $gained = array_diff_key(fl_sl_values($after->settings['nodes']), $before);
    ksort($gained);
    $again = $h->manager()->import(fl_sl_payload(fl_sl_old()));

    expect(array_column($run['items'], 'status'))->toBe([StyleLooks::ADDS])
        ->and(array_intersect_key(fl_sl_values($after->settings['nodes']), $before))->toBe($before)
        ->and($gained)->toBe([
            'button.bgColor.focus' => 'ink', 'button.boxShadow.mediaFocus' => '0px_0px_0px_2px_#ffffff', 'button.outlineColor.mediaFocus' => 'black',
            'button.outlineInset.focus' => 'out-medium', 'button.outlineInset.mediaFocus' => 'out-medium', 'button.outlineStyle.focus' => 'solid',
            'button.outlineStyle.mediaFocus' => 'solid', 'button.outlineWidth.focus' => 'medium', 'button.outlineWidth.mediaFocus' => 'medium',
        ])
        ->and(count($run['items'][0]['added']))->toBe(count($gained))
        ->and($after->shippedHash)->toBe($edited->shippedHash)
        ->and($after->isModified())->toBeTrue()
        ->and(array_column($again->items(), 'action'))->toBe(['skip'])
        ->and(array_column($again->items()[0]['warnings'], 'code'))->toContain(PresetManager::W_EDITED_KEPT);
});

it("gives a button or link style from Figma the media ring under Focus over an image, its white band kept by the groups the style's root takes", function () {
    $h = Harness::real();
    $media = [];
    foreach (StylePresetBuilder::COMPONENTS as $component => $root) {
        $definition = $h->catalog->component($component)->definition();
        $allowed = array_combine($definition->nodeIds('default'), array_map(static fn (string $id): array => $definition->allowedGroups('default', $id) ?? [], $definition->nodeIds('default')));
        $style = StylePresetBuilder::keyboardLooks($h->catalog->registry(), $component, [$root => ['style' => []]], $allowed)[$root]['style'];
        $media[$component] = array_map(static fn (string $group): ?string => $style[$group][Registry::MEDIA_FOCUS] ?? null, array_keys(Registry::MEDIA_RING['outside']));
    }

    expect($media)->toBe(array_fill_keys(array_keys(StylePresetBuilder::COMPONENTS), array_values(Registry::MEDIA_RING['outside'])));
});

it('leaves a style that has the looks an import gives as it is', function () {
    $h = Harness::real();
    $definition = $h->catalog->component('button-style')->definition();
    $allowed = array_combine($definition->nodeIds('default'), array_map(static fn (string $id): array => $definition->allowedGroups('default', $id) ?? [], $definition->nodeIds('default')));
    $looked = StylePresetBuilder::keyboardLooks($h->catalog->registry(), 'button-style', ['button' => ['style' => fl_sl_old()]], $allowed);
    $h->manager()->import(fl_sl_payload($looked['button']['style']));
    $imported = fl_sl_stored($h);
    $writes = count($h->config->writes);
    $run = StyleLooks::run($h->manager(), fl_sl_map(fl_sl_uid()), false);

    expect(array_column($run['items'], 'status'))->toBe([StyleLooks::COMPLETE])
        ->and($run['items'][0]['added'])->toBe([])
        ->and(count($h->config->writes))->toBe($writes)
        ->and(fl_sl_stored($h)->settings)->toBe($imported->settings);
});

it('keeps a style as imported when it was, so importing its file again still updates it', function () {
    $h = Harness::real();
    $h->manager()->import(fl_sl_payload(fl_sl_old()));
    StyleLooks::run($h->manager(), fl_sl_map(fl_sl_uid()), false);
    $after = fl_sl_stored($h);
    $again = $h->manager()->import(fl_sl_payload(['textColor' => 'black'] + fl_sl_old()));

    expect($after->isModified())->toBeFalse()
        ->and(fl_sl_values($after->settings['nodes']))->toHaveKeys(['button.bgColor.focus', 'button.outlineColor.focus', 'button.scale.pressed'])
        ->and(array_column($again->items(), 'action'))->toBe(['update'])
        ->and(fl_sl_stored($h)->settings['nodes']['button']['style']['textColor'])->toBe('black');
});

it('draws no outline on a style whose box shadow is its focus ring, nor the media ring over an image', function () {
    $h = Harness::real();
    $h->manager()->import(fl_sl_payload(['boxShadow' => ['focus' => 'md']] + fl_sl_old()));
    $run = StyleLooks::run($h->manager(), fl_sl_map(fl_sl_uid()), false);
    $style = fl_sl_stored($h)->settings['nodes']['button']['style'];

    expect(array_column($run['items'], 'status'))->toBe([StyleLooks::ADDS])
        ->and($style['boxShadow'])->toBe(['focus' => 'md'])
        ->and(array_keys(array_intersect_key($style, Registry::FOCUS_RING['outside'])))->toBe([])
        ->and($style['bgColor'])->toBe(['base' => 'black', 'hover' => 'ink', 'focus' => 'ink'])
        ->and($style['scale'])->toBe(['pressed' => '97']);
});

it('keeps a look a style has under Focus over an image, and adds no media ring around it', function () {
    $h = Harness::real();
    $h->manager()->import(fl_sl_payload(['outlineColor' => ['mediaFocus' => 'white']] + fl_sl_old()));
    $run = StyleLooks::run($h->manager(), fl_sl_map(fl_sl_uid()), false);
    $style = fl_sl_stored($h)->settings['nodes']['button']['style'];
    $media = array_filter(array_map(static fn (mixed $value): mixed => is_array($value) ? ($value[Registry::MEDIA_FOCUS] ?? null) : null, $style), static fn (mixed $value): bool => $value !== null);

    expect(array_column($run['items'], 'status'))->toBe([StyleLooks::ADDS])
        ->and($media)->toBe(['outlineColor' => 'white'])
        ->and($style['outlineColor']['focus'] ?? null)->toBe(Registry::FOCUS_RING['outside']['outlineColor']);
});

it('reads the style presets of map.json, every file and status, once each', function () {
    $entry = static fn (string $component, ?string $preset, string $status = 'proposed'): array => ['component' => $component, 'name' => 'x', 'status' => $status] + ($preset === null ? [] : ['preset' => $preset]);
    $mapping = new Mapping(['schema' => Mapping::SCHEMA, 'components' => [
        'aBO6tKTGKPyZFnKAWRG9Vn/Button|Style=Primary' => $entry('button-style', 'u-1'),
        '8VW2gunA28l3ZGMtMl1Y9X/Text link|Style=Nav' => $entry('link-style', 'u-2', 'confirmed'),
        'Button / Ghost|Style=Default' => $entry('button-style', 'u-3'),
        '8VW2gunA28l3ZGMtMl1Y9X/Text link|Style=Shared' => $entry('link-style', 'u-1'),
        '8VW2gunA28l3ZGMtMl1Y9X/Broken|Style=X' => $entry('button-style', null),
        '8VW2gunA28l3ZGMtMl1Y9X/Card' => $entry('features', 'u-4'),
    ]]);

    expect($mapping->stylePresets(array_keys(StylePresetBuilder::COMPONENTS)))->toBe(['u-1' => 'button-style', 'u-2' => 'link-style', 'u-3' => 'button-style'])
        ->and((new Mapping())->stylePresets(['button-style']))->toBe([])
        ->and((new Mapping(['schema' => Mapping::SCHEMA, 'components' => 'broken']))->stylePresets(['button-style']))->toBe([]);
});

it('adds nothing and saves nothing when it runs again', function () {
    $h = Harness::real();
    $h->manager()->import(fl_sl_payload(fl_sl_old()));
    StyleLooks::run($h->manager(), fl_sl_map(fl_sl_uid()), false);
    $first = fl_sl_stored($h);
    $writes = count($h->config->writes);
    $again = StyleLooks::run($h->manager(), fl_sl_map(fl_sl_uid()), false);

    expect(array_column($again['items'], 'status'))->toBe([StyleLooks::COMPLETE])
        ->and(count($h->config->writes))->toBe($writes)
        ->and(fl_sl_stored($h)->settings)->toBe($first->settings);
});

it('writes nothing while admin changes are off, and its dry run lists the same lines', function () {
    $h = Harness::real();
    $h->manager()->import(fl_sl_payload(fl_sl_old()));
    $imported = fl_sl_stored($h);
    $writes = count($h->config->writes);
    $config = $h->config->values;
    $editable = StyleLooks::lines(StyleLooks::run($h->manager(), fl_sl_map(fl_sl_uid()), true)['items']);
    $h->canEdit = false;
    $refused = StyleLooks::run($h->manager(), fl_sl_map(fl_sl_uid()), false);
    $dry = StyleLooks::run($h->manager(), fl_sl_map(fl_sl_uid()), true);

    expect($refused)->toBe(['readOnly' => true, 'items' => []])
        ->and($dry['readOnly'])->toBeFalse()
        ->and(StyleLooks::lines($dry['items']))->toBe($editable)
        ->and($editable)->toBe([
            '  primary  “Button · Primary”  ' . fl_sl_uid() . '  takes 11 keyboard look(s):',
            '    + button  bgColor  focus  ink',
            '    + button  outlineStyle  focus  solid',
            '    + button  outlineStyle  mediaFocus  solid',
            '    + button  outlineWidth  focus  medium',
            '    + button  outlineWidth  mediaFocus  medium',
            '    + button  outlineInset  focus  out-medium',
            '    + button  outlineInset  mediaFocus  out-medium',
            '    + button  outlineColor  focus  ink-accent',
            '    + button  outlineColor  mediaFocus  black',
            '    + button  boxShadow  mediaFocus  0px_0px_0px_2px_#ffffff',
            '    + button  scale  pressed  97',
            '  1 take looks, 0 have them, 0 not stored, 0 left as they are',
        ])
        ->and(count($h->config->writes))->toBe($writes)
        ->and($h->config->values)->toBe($config)
        ->and(fl_sl_stored($h))->toEqual($imported);
});

it('leaves the library\'s and the site\'s own presets as they are, and names a style the site does not store', function () {
    $h = Harness::real();
    $own = $h->create('button-style', 'default', 'own', ['nodes' => ['button' => ['style' => fl_sl_old()]]], 'Own')->preset;
    $writes = count($h->config->writes);
    $run = StyleLooks::run($h->manager(), fl_sl_map($own->uid, 'a1b2c3d4-0000-4000-8000-0000000004ff'), false);

    expect(array_column($run['items'], 'status'))->toBe([StyleLooks::NOT_IMPORTED, StyleLooks::MISSING])
        ->and(count($h->config->writes))->toBe($writes)
        ->and(StyleLooks::lines($run['items']))->toBe([
            "  own  “Own”  {$own->uid}  left as it is: the library's or the site's own, not an import",
            '  a1b2c3d4-0000-4000-8000-0000000004ff  not stored: map.json names this button-style preset, the site has none',
            '  0 take looks, 0 have them, 1 not stored, 1 left as they are',
        ]);
});
