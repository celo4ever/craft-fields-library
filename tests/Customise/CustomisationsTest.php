<?php

use celo4ever\fieldslibrary\customise\Customisations;
use celo4ever\fieldslibrary\customise\Originals;

// How the site customises each component (P2-CONTRACTS §1.6), as components/check and the CP read it: each mark, an
// original that changed since its copy (with the two files to diff), and what a customisation no longer meets.

const FL_CU_ORIGINAL = "<div {{ fl.attrs(c, 'section') }}>\n\t{% block before %}{% endblock %}\n\t<h2 {{ fl.attrs(c, 'title') }}>{{ p.title }}</h2>\n\t{% block after %}{% endblock %}\n</div>\n";

// Pre:  $files maps an absolute path to its text
// Post: returns Customisations::of() over $components, $overrides and $records, reading $files
function fl_cu_of(array $components, array $overrides, array $records, array $files = []): array
{
    return Customisations::of(
        $components,
        $overrides,
        $records,
        '/site/fields-library/originals',
        static fn (string $path): ?string => $files[$path] ?? null,
        static fn (string $dir): array => array_values(array_map(static fn (string $path): string => substr($path, strlen($dir) + 1), array_filter(array_keys($files), static fn (string $path): bool => str_starts_with($path, "{$dir}/")))),
    );
}

// Pre:  none
// Post: returns a component entry of Customisations::of()
function fl_cu_component(string $dir, bool $site = false, ?string $replaced = null, bool $import = false, array $blocks = ['default' => ['before', 'after']], bool $detached = false): array
{
    return ['dir' => $dir, 'replaced' => $replaced, 'site' => $site, 'import' => $import, 'detached' => $detached, 'blocks' => $blocks];
}

it('marks a package Structure mode made as own (structure)', function () {
    $component = fl_cu_component('/site/fields-library/components/pricing-cards', site: true) + ['structure' => true];
    $of = fl_cu_of(['pricing-cards' => $component], [], []);

    expect($of['pricing-cards']['marks'])->toBe(['own'])
        ->and($of['pricing-cards']['variants'])->toBe(['own' => ['structure']]);
});

it('marks a site package no other source has as own, and leaves the library and imports unmarked', function () {
    $of = fl_cu_of([
        'hero' => fl_cu_component('/plugin/hero'),
        'key-figures' => fl_cu_component('/site/components/key-figures', site: true),
        'area-cta' => fl_cu_component('/site/components/area-cta', site: true, import: true),
    ], [], []);

    expect(array_keys($of))->toBe(['key-figures'])
        ->and($of['key-figures'])->toBe(['marks' => ['own'], 'variants' => [], 'originalChanged' => false, 'findings' => []]);
});

it('marks a detached import detached, not own: it came from Figma, the site did not make it', function () {
    $of = fl_cu_of(['home-pricing' => fl_cu_component('/site/components/home-pricing', site: true, detached: true)], [], []);

    expect($of['home-pricing'])->toBe(['marks' => ['detached'], 'variants' => [], 'originalChanged' => false, 'findings' => []]);
});

it('marks a wrap, and names the blocks it fills that its original does not declare', function () {
    $wrap = ['path' => '_fl/hero/templates/default.twig', 'text' => "{% extends '_fl-original/hero/templates/default.twig' %}{% block before %}x{% endblock %}{% block footer %}y{% endblock %}"];
    $of = fl_cu_of(['hero' => fl_cu_component('/plugin/hero')], ['hero' => ['default' => $wrap]], []);

    expect($of['hero']['marks'])->toBe(['wrapped'])
        ->and($of['hero']['variants'])->toBe(['wrapped' => ['default']])
        ->and($of['hero']['findings'][0]['message'])->toBe('_fl/hero/templates/default.twig fills blocks its original does not declare: footer (declared: before, after).');
});

it('marks an eject, tells when its original changed with the two files to diff, and names the elements the copy lost', function () {
    $copy = ['path' => '_fl/hero/templates/default.twig', 'text' => "{#- Ejected -#}<div {{ fl.attrs(c, 'section') }}></div>"];
    $records = ['hero' => ['record' => ['schema' => Originals::SCHEMA, 'component' => 'hero', 'kind' => 'eject', 'variants' => ['default']], 'files' => ['templates/default.twig' => FL_CU_ORIGINAL]]];
    $same = fl_cu_of(['hero' => fl_cu_component('/plugin/hero')], ['hero' => ['default' => $copy]], $records, ['/plugin/hero/templates/default.twig' => FL_CU_ORIGINAL]);
    $moved = fl_cu_of(['hero' => fl_cu_component('/plugin/hero')], ['hero' => ['default' => $copy]], $records, ['/plugin/hero/templates/default.twig' => FL_CU_ORIGINAL . "<!-- new -->\n"]);

    expect($same['hero']['marks'])->toBe(['ejected'])
        ->and($same['hero']['originalChanged'])->toBeFalse()
        ->and(array_column($same['hero']['findings'], 'message'))->toBe(['_fl/hero/templates/default.twig renders no title of its original: the editor cannot select them.'])
        ->and($moved['hero']['originalChanged'])->toBeTrue()
        ->and($moved['hero']['findings'][0])->toBe(['kind' => 'changed', 'message' => 'The original of _fl/hero/templates/default.twig changed since it was ejected.', 'diff' => ['/site/fields-library/originals/hero/templates/default.twig', '/plugin/hero/templates/default.twig']]);
});

it('marks a fork and names each file of its original that changed, was added or was removed since', function () {
    $records = ['faqs' => ['record' => ['schema' => Originals::SCHEMA, 'component' => 'faqs', 'kind' => 'fork', 'variants' => []], 'files' => ['component.php' => 'a', 'templates/columns.twig' => 'b', 'presets/old.json' => 'c']]];
    $files = ['/plugin/faqs/component.php' => 'a', '/plugin/faqs/templates/columns.twig' => 'b2', '/plugin/faqs/presets/new.json' => 'd'];
    $of = fl_cu_of(['faqs' => fl_cu_component('/site/components/faqs', site: true, replaced: '/plugin/faqs')], [], $records, $files);
    $unrecorded = fl_cu_of(['faqs' => fl_cu_component('/site/components/faqs', site: true, replaced: '/plugin/faqs')], [], []);

    expect($of['faqs']['marks'])->toBe(['fork'])
        ->and($of['faqs']['originalChanged'])->toBeTrue()
        ->and(array_column($of['faqs']['findings'], 'message'))->toBe([
            'templates/columns.twig changed in the original since the fork.',
            'presets/old.json was removed from the original since the fork.',
            'presets/new.json was added to the original since the fork.',
        ])
        ->and($of['faqs']['findings'][0]['diff'])->toBe(['/site/fields-library/originals/faqs/templates/columns.twig', '/plugin/faqs/templates/columns.twig'])
        ->and($unrecorded['faqs']['findings'][0]['kind'])->toBe('problem');
});

it('marks a site template with no record as an override, a shared fragment\'s too, and an ejected copy that is gone', function () {
    $records = ['cta' => ['record' => ['schema' => Originals::SCHEMA, 'component' => 'cta', 'kind' => 'eject', 'variants' => ['default']], 'files' => []]];
    $of = fl_cu_of(
        ['hero' => fl_cu_component('/plugin/hero'), 'cta' => fl_cu_component('/plugin/cta')],
        ['hero' => ['default' => ['path' => '_fl/hero/templates/default.twig', 'text' => '<div></div>']], Customisations::FRAGMENTS => ['heading' => ['path' => '_fl/_fragments/heading.twig', 'text' => '<h2></h2>']]],
        $records,
    );

    expect($of['hero']['marks'])->toBe(['override'])
        ->and($of['hero']['findings'][0]['message'])->toContain('has no record of its original')
        ->and($of[Customisations::FRAGMENTS]['variants'])->toBe(['override' => ['heading']])
        ->and($of['cta']['findings'][0]['message'])->toBe('The ejected copy of cta · default is gone: delete its original under /site/fields-library/originals/cta.');
});

it('keeps each copied original with its record, an eject\'s variants added to the earlier ones', function () {
    $root = sys_get_temp_dir() . '/fl-cu-' . bin2hex(random_bytes(4));
    $meta = ['from' => 'the Fields Library plugin', 'pluginVersion' => '2.3.0', 'schemaVersion' => '2.9.0', 'copiedAt' => '2026-11-04'];
    Originals::write($root, 'feature', Originals::EJECT, ['templates/grid.twig' => 'g'], ['grid'], $meta);
    Originals::write($root, 'feature', Originals::EJECT, ['templates/list.twig' => 'l'], ['list'], $meta);
    $read = Originals::read($root);
    array_map('unlink', [...glob("{$root}/feature/templates/*") ?: [], "{$root}/feature/original.json"]);
    rmdir("{$root}/feature/templates");
    rmdir("{$root}/feature");
    rmdir($root);

    expect($read['feature']['record'])->toBe(['schema' => Originals::SCHEMA, 'component' => 'feature', 'kind' => 'eject', 'variants' => ['grid', 'list']] + $meta)
        ->and($read['feature']['files'])->toBe(['templates/grid.twig' => 'g', 'templates/list.twig' => 'l']);
});

it('tells the preset editor what renders a preset instead of, or around, its component\'s own template', function () {
    $entry = ['marks' => ['fork', 'ejected', 'wrapped'], 'variants' => ['ejected' => ['grid'], 'wrapped' => ['list']], 'originalChanged' => false, 'findings' => []];

    expect(Customisations::notice($entry, 'grid'))->toBe("The site's copy of this template renders it (templates/_fl, ejected): edit the markup there.")
        ->and(Customisations::notice($entry, 'list'))->toBe('A site template wraps this template (templates/_fl): the preview shows what it adds.')
        ->and(Customisations::notice($entry, 'split'))->toBe("This component is the site's fork of the library's: its templates and presets are the site's to edit.")
        ->and(Customisations::notice(['originalChanged' => true] + $entry, 'grid'))->toEndWith('Its original changed since: run php craft fields-library/components/check.')
        ->and(Customisations::notice(['marks' => ['own'], 'variants' => [], 'originalChanged' => false, 'findings' => []], 'default'))->toBeNull()
        ->and(Customisations::notice(null, 'default'))->toBeNull()
        ->and(Customisations::summary($entry))->toBe(['marks' => ['fork', 'ejected', 'wrapped'], 'variants' => ['ejected' => ['grid'], 'wrapped' => ['list']], 'originalChanged' => false]);
});
