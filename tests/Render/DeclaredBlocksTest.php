<?php

use celo4ever\fieldslibrary\customise\TemplateText;
use celo4ever\fieldslibrary\manifest\ManifestException;
use celo4ever\fieldslibrary\manifest\ManifestLoader;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;
use celo4ever\fieldslibrary\tests\Render\Support\ShippedPresetSource;

// A component template's declared blocks (P3-CONTRACTS §1): the Twig blocks a site template that extends it through
// _fl-original may override. They are public API, so every plugin template defines exactly the blocks its manifest's
// variant declares, and a site wrap renders the original with its own block contents.

it('defines in every plugin template exactly the blocks its variant declares', function () {
    $library = RenderHarness::library();
    $checked = 0;
    foreach ($library->all() as $definition) {
        foreach ($definition->variantNames() as $variant) {
            $file = $definition->dir() . "/templates/{$variant}.twig";
            $defined = TemplateText::blocks((string) file_get_contents($file));
            sort($defined);
            $declared = $definition->blocks($variant);
            sort($declared);
            expect($defined)->toBe($declared, "{$definition->handle()}/{$variant}");
            $checked++;
        }
    }

    expect($checked)->toBe(40);
});

it('reads the blocks a template defines at its own level, not an embed\'s or a comment\'s', function () {
    $twig = "{# {% block note %} #}\n<div>{% block before %}{% endblock %}{% embed 'x' %}{% block content %}a{% endblock %}{% endembed %}{%- block item -%}{% endblock %}</div>";

    expect(TemplateText::blocks($twig))->toBe(['before', 'item'])
        ->and(TemplateText::extends("{% extends '_fl-original/hero/templates/default.twig' %}"))->toBe('_fl-original/hero/templates/default.twig')
        ->and(TemplateText::extends('<div></div>'))->toBeNull()
        ->and(TemplateText::nodeIds("<div {{ fl.attrs(c, 'section') }}>{% include 'b' with {id: 'button'} only %}{{ fl.cls(c, 'hr') }}"))->toBe(['section', 'button', 'hr']);
});

it('refuses a variant\'s blocks that are not distinct camelCase names', function () {
    $manifest = require dirname(__DIR__, 2) . '/src/components/hero/component.php';
    $manifest['variants']['default']['blocks'] = ['before', 'Item', 'before'];

    expect(fn () => (new ManifestLoader())->fromArray($manifest, RenderHarness::registry()))
        ->toThrow(fn (ManifestException $e) => expect(array_column($e->errors(), 'path'))->toBe(['variants.default.blocks[1]', 'variants.default.blocks[2]']));
});

it('renders a site wrap: the original through _fl-original, with the blocks the wrap fills', function () {
    $dir = sys_get_temp_dir() . '/fl-wrap-' . bin2hex(random_bytes(4));
    mkdir("{$dir}/_fl/columns/templates", 0775, true);
    file_put_contents("{$dir}/_fl/columns/templates/default.twig", implode("\n", [
        "{% extends '_fl-original/columns/templates/default.twig' %}",
        '{% block before %}<p class="site-note">Prices include VAT</p>{% endblock %}',
        '{% block item %}{{ parent() }}<span class="site-rank">#{{ loop.index }}</span>{% endblock %}',
    ]));
    $entry = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/src/components/columns/presets/feature-grid.json'), true, 512, JSON_THROW_ON_ERROR);
    $preset = new Preset($entry['uid'], 'columns', $entry['variant'], 'feature-grid', $entry['name'], 1, $entry['settings']);
    $harness = RenderHarness::make(['overrideDir' => $dir, 'presets' => new ShippedPresetSource([$preset])]);
    $html = (string) $harness->engine->renderPreset('columns', $preset, ['mode' => 'preview']);
    $original = (string) RenderHarness::make(['presets' => new ShippedPresetSource([$preset])])->engine->renderPreset('columns', $preset, ['mode' => 'preview']);
    array_map('unlink', glob("{$dir}/_fl/columns/templates/*") ?: []);
    rmdir("{$dir}/_fl/columns/templates");
    rmdir("{$dir}/_fl/columns");
    rmdir("{$dir}/_fl");
    rmdir($dir);

    $items = substr_count($original, 'data-fl-node="item"');
    expect($items)->toBeGreaterThan(0)
        ->and($html)->toContain('<p class="site-note">Prices include VAT</p>')
        ->and(substr_count($html, 'class="site-rank"'))->toBe($items)
        ->and($html)->toContain('<span class="site-rank">#' . $items . '</span>')
        ->and(substr_count($html, 'data-fl-node="item"'))->toBe($items)
        ->and(strip_tags(preg_replace('/<p class="site-note">.*?<\/p>|<span class="site-rank">.*?<\/span>/', '', $html)))->toBe(strip_tags($original));
});
