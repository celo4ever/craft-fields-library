<?php

use celo4ever\fieldslibrary\controls\Compiler;
use celo4ever\fieldslibrary\controls\RegistryBuilder;
use celo4ever\fieldslibrary\controls\Shapes;
use celo4ever\fieldslibrary\controls\TokenSets;
use celo4ever\fieldslibrary\css\SourceList;

// A Section's shape dividers (docs/specs/DIVIDERS.md): the plugin's twelve shapes, each a mask a utility applies, which
// cuts the element's background colour to the shape; the site's build gets every utility through _fl-sources.css.

// Pre:  none
// Post: returns the registry built with the default token sets
function fl_sh_registry(): celo4ever\fieldslibrary\controls\Registry
{
    return RegistryBuilder::build(RegistryBuilder::loadSources(dirname(__DIR__, 2) . '/src/controls'), TokenSets::defaults());
}

it('draws twelve shapes, each an SVG that stretches to its box', function () {
    expect(array_keys(Shapes::SHAPES))->toBe(['slant', 'triangle', 'triangle-offset', 'arrow', 'curve', 'curve-offset', 'wave', 'waves', 'mountains', 'zigzag', 'clouds', 'steps']);
    foreach (array_keys(Shapes::SHAPES) as $slug) {
        $url = Shapes::url($slug);
        expect($url)->toStartWith('data:image/svg+xml,')
            ->and($url)->not->toContain('"')
            ->and($url)->not->toContain('#');
        $svg = simplexml_load_string(rawurldecode(substr($url, strlen('data:image/svg+xml,'))));
        expect($svg)->not->toBeFalse($slug)
            ->and((string) $svg['viewBox'])->toBe('0 0 1200 120')
            ->and((string) $svg['preserveAspectRatio'])->toBe('none')
            ->and($svg->children()->count())->toBeGreaterThan(0);
    }
});

it('gives each shape a utility that masks the element and repeats it across, all of them compiled', function () {
    $css = Shapes::css();

    expect(substr_count($css, '@utility fl-shape-'))->toBe(12)
        ->and($css)->toContain("@utility fl-shape-wave {\n  mask-image: url(\"" . Shapes::url('wave') . "\");\n  mask-size: calc(100% / var(--fl-shape-repeat, 1)) 100%;\n  mask-repeat: repeat-x;\n}")
        ->and($css)->toContain('@source inline("fl-shape-{slant,triangle,triangle-offset,arrow,curve,curve-offset,wave,waves,mountains,zigzag,clouds,steps}");')
        ->and(SourceList::fileContent('/app/src/css', '/app/plugins/fields-library', []))->toEndWith($css);
});

it('offers a Shape, for every breakpoint at once, and a Repeat per breakpoint, on a Section divider only', function () {
    $registry = fl_sh_registry();
    $shape = $registry->group('shape');
    $repeat = $registry->group('shapeRepeat');
    $offering = array_keys(array_filter($registry->toArray()['profiles'], static fn (array $groups): bool => in_array('shape', $groups, true)));

    expect(array_column($shape['values'], 'class', 'value'))->toMatchArray(['wave' => 'fl-shape-wave', 'zigzag' => 'fl-shape-zigzag'])
        ->and(count($shape['values']))->toBe(12)
        ->and($shape['responsive'])->toBeFalse()
        ->and($shape['states'])->toBe([])
        ->and(array_column($repeat['values'], 'class', 'value'))->toBe(['1' => '[--fl-shape-repeat:1]', '2' => '[--fl-shape-repeat:2]', '3' => '[--fl-shape-repeat:3]', '4' => '[--fl-shape-repeat:4]', '5' => '[--fl-shape-repeat:5]', '6' => '[--fl-shape-repeat:6]'])
        ->and($repeat['responsive'])->toBeTrue()
        ->and($offering)->toBe(['section:divider'])
        ->and($registry->toArray()['profiles']['section:divider'])->toBe(['shape', 'shapeRepeat', 'bgColor', 'opacity', 'imageHeight', 'scaleX', 'scaleY']);
    $classes = (new Compiler($registry))->compileNode(['style' => ['shape' => 'zigzag', 'shapeRepeat' => ['base' => '2', 'md' => '4'], 'bgColor' => 'white']]);

    expect(Compiler::splitTokens($classes))->toContain('fl-shape-zigzag', '[--fl-shape-repeat:2]', 'md:[--fl-shape-repeat:4]', 'bg-white');
});

it('shows each shape in the editor as a swatch of it, under its name', function () {
    $values = fl_sh_registry()->display()['values'];

    expect($values['shape']['wave']['label'])->toBe('Wave')
        ->and($values['shape']['wave']['preview'])->toEqual(['maskImage' => 'url("' . Shapes::url('wave') . '")', 'maskSize' => '100% 100%', 'maskRepeat' => 'no-repeat', 'backgroundColor' => 'currentColor'])
        ->and($values['shapeRepeat']['3']['label'])->toBe('3');
});
