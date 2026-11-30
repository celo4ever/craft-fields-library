<?php

use celo4ever\fieldslibrary\brand\BrandNames;
use celo4ever\fieldslibrary\controls\RegistryBuilder;
use celo4ever\fieldslibrary\controls\TokenSets;

// The names no Brand token may take (BrandNames::RESERVED_COLORS and RESERVED_TEXT_STYLES, docs/specs/BRAND-TOKENS.md §2):
// a Brand colour's or text style's value key is its bare slug, so one named as a value its groups already offer would
// give two tokens one key; and the keywords a Figma file's white and black load as.

// Pre:  none
// Post: returns group => its literal value keys, for every colour group of src/controls/groups/*.php (a group that
//       offers the Brand's colours: the textColors, bgColors or namedColors token sets)
function fl_bnt_colour_literals(): array
{
    $literals = [];
    foreach (RegistryBuilder::loadSources(dirname(__DIR__, 2) . '/src/controls')['groups'] as $name => $group) {
        $sets = array_filter(array_column($group['values'], '@tokens'));
        if (array_intersect($sets, ['textColors', 'bgColors', 'namedColors']) !== []) {
            $literals[$name] = array_values(array_filter(array_column($group['values'], 'value'), 'is_string'));
        }
    }

    return $literals;
}

it('reserves every literal colour a colour group offers whose key a Brand colour could be named', function () {
    $literals = fl_bnt_colour_literals();

    expect($literals)->toHaveKeys(['textColor', 'bgColor', 'borderColor', 'outlineColor']);
    foreach ($literals as $group => $values) {
        foreach (array_filter($values, static fn (string $value): bool => preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $value) === 1) as $value) {
            expect(in_array($value, BrandNames::RESERVED_COLORS, true))->toBeTrue("{$group}: {$value} is not reserved");
        }
    }
});

it('reserves the colours that follow the background, which every colour group offers as value keys', function () {
    expect(BrandNames::RESERVED_COLORS)->toContain(...TokenSets::INK)
        ->toContain(...TokenSets::INK_SURFACES);
});

it('reserves no stop of the library\'s colour groups, which every Brand has', function () {
    expect(array_intersect(BrandNames::RESERVED_COLORS, BrandNames::stops(BrandNames::COLOR_GROUPS)))->toBe([]);
});

it('offers white and black, the keywords a Figma file\'s white and black load as, in every colour group Translate writes', function (string $group) {
    expect(fl_bnt_colour_literals()[$group])->toContain('white', 'black');
})->with(['textColor', 'bgColor', 'borderColor', 'outlineColor', 'underlineColor', 'placeholderColor', 'caretColor']);

it('offers white and black in textDecorationColor, where BrandTokensUpgrade renames a stored c-white or c-black', function () {
    expect(fl_bnt_colour_literals()['textDecorationColor'])->toContain('white', 'black');
});

it('reserves for no text style every literal size textSize offers whose key a text style could be named', function () {
    $textSize = RegistryBuilder::loadSources(dirname(__DIR__, 2) . '/src/controls')['groups']['textSize'];
    $literals = array_values(array_filter(array_column($textSize['values'], 'value'), static fn (mixed $value): bool => is_string($value) && preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $value) === 1));

    expect($literals)->not->toBe([])
        ->and(BrandNames::RESERVED_TEXT_STYLES)->toBe($literals)
        ->and(array_intersect(BrandNames::RESERVED_TEXT_STYLES, BrandNames::TEXT_STYLES))->toBe([]);
});

it('names the same reserved colours in the Brand page, which never gives a new named colour one of them as its slug', function () {
    $source = (string) file_get_contents(dirname(__DIR__, 2) . '/resources/editor/src/brand/model.ts');
    preg_match('/export const RESERVED_COLORS: ReadonlyArray<string> = \[(.*?)\];/s', $source, $m);
    preg_match_all("/'([a-z0-9-]+)'/", $m[1] ?? '', $names);

    expect($names[1])->toBe(BrandNames::RESERVED_COLORS);
});

it('reserves for no spacing token every value a spacing group offers of its own whose key a token could be named (BRAND-TOKENS.md phase 6)', function () {
    $sources = RegistryBuilder::loadSources(dirname(__DIR__, 2) . '/src/controls');
    $scales = (new ReflectionClassConstant(RegistryBuilder::class, 'SCALES'))->getValue();
    $literals = [];
    foreach ($sources['groups'] as $group) {
        if (!in_array('spacing', array_filter(array_column($group['values'], '@tokens')), true)) {
            continue;
        }
        foreach ($group['values'] as $entry) {
            $keys = isset($entry['@scale']) ? $scales[$entry['@scale']] : (isset($entry['value']) ? [(string) $entry['value']] : []);
            foreach ($keys as $key) {
                if (preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', (string) $key) === 1) {
                    $literals[(string) $key] = true;
                }
            }
        }
    }

    expect($literals)->not->toBe([]);
    foreach (array_keys($literals) as $key) {
        expect(BrandNames::reservedSpacing((string) $key))->toBeTrue("spacing: {$key} is not reserved");
    }
    foreach ([...BrandNames::SPACING, 'space-24', 'gutter'] as $name) {
        expect(BrandNames::reservedSpacing($name))->toBeFalse("spacing: {$name} is reserved");
    }
});

it('reserves for no radius token the radius the controls offer of their own, a fixed xl, 2xl or 3xl yielding to a Brand radius instead', function () {
    $radius = RegistryBuilder::loadSources(dirname(__DIR__, 2) . '/src/controls')['groups']['borderRadius'];
    $literals = array_values(array_filter($radius['values'], static fn (array $entry): bool => isset($entry['value'])));

    foreach ($literals as $entry) {
        $yields = ($entry['yields'] ?? null) === 'radius';
        expect(in_array($entry['value'], BrandNames::RESERVED_RADIUS, true) || $yields || $entry['value'] === 'full')->toBeTrue("radius: {$entry['value']} is neither reserved nor yielding");
    }
    expect(array_values(array_column(array_filter($literals, static fn (array $entry): bool => ($entry['yields'] ?? null) === 'radius'), 'value')))->toBe(BrandNames::YIELDING_RADIUS)
        ->and(BrandNames::RESERVED_RADIUS)->toBe(['none', 'inherit'])
        ->and(array_intersect(BrandNames::RESERVED_RADIUS, BrandNames::RADIUS))->toBe([]);
});
