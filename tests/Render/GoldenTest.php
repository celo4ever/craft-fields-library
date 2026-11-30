<?php

use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\render\RenderEngine;
use celo4ever\fieldslibrary\tests\Render\GoldenFixtures;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;
use celo4ever\fieldslibrary\tests\Render\Support\ShippedPresetSource;

// The v2 render goldens: every shipped preset rendered on the host (RenderHarness: no Craft, no DB) and
// compared with tests/golden/v2/<component>/<handle>.<mode>.html.
// - preview: renderPreset() in preview mode, as the editor previews a preset: the manifest placeholders,
//   the preset's samples (no sample asset resolves here, so a sample shows the MAN5 neutral placeholder) and
//   the editor repeat defaults;
// - site: the preset over GoldenFixtures content (the same placeholders as Craft content), through
//   renderBlock(), renderGlobal() or the testimonials → card item call. button-style and link-style have no
//   site golden: the site renders them only as the button and link classes of other components.
// Each case renders with its own harness. Both sides are compared after fl_gd_normalize().
//
//   FL_UPDATE_GOLDENS=1 ./vendor/bin/pest tests/Render/GoldenTest.php
// rewrites every golden and deletes the ones no case renders any more.

const FL_GD_UPDATE_COMMAND = 'FL_UPDATE_GOLDENS=1 ./vendor/bin/pest tests/Render/GoldenTest.php';

// Pre:  none
// Post: returns the golden directory, tests/golden/v2
function fl_gd_dir(): string
{
    return dirname(__DIR__) . '/golden/v2';
}

// Pre:  none
// Post: returns true when FL_UPDATE_GOLDENS=1 asks to rewrite the goldens
function fl_gd_updating(): bool
{
    return getenv('FL_UPDATE_GOLDENS') === '1';
}

// Pre:  none
// Post: returns '<component>/<handle>.<mode>' => [component, handle, mode] for every shipped preset in
//       preview mode and, where GoldenFixtures gives it content, in site mode; sorted by key
function fl_gd_cases(): array
{
    $library = RenderHarness::library();
    $cases = [];
    foreach (ShippedPresetSource::shipped()->all() as $preset) {
        $cases["{$preset->component}/{$preset->handle}.preview"] = [$preset->component, $preset->handle, RenderEngine::MODE_PREVIEW];
        if (GoldenFixtures::site($library, $preset) !== null) {
            $cases["{$preset->component}/{$preset->handle}.site"] = [$preset->component, $preset->handle, RenderEngine::MODE_SITE];
        }
    }
    ksort($cases, SORT_STRING);

    return $cases;
}

// Pre:  $component/$handle is a shipped preset; $mode is 'preview', or 'site' for a preset with site content
// Post: returns the preset rendered in $mode by a fresh harness
function fl_gd_render(string $component, string $handle, string $mode): string
{
    $preset = ShippedPresetSource::shipped()->byHandle($component, $handle);
    if (!$preset instanceof Preset) {
        throw new RuntimeException("No shipped preset {$component}/{$handle}.");
    }
    if ($mode === RenderEngine::MODE_PREVIEW) {
        return (string) RenderHarness::make()->engine->renderPreset($component, $preset, ['mode' => RenderEngine::MODE_PREVIEW]);
    }
    $site = GoldenFixtures::site(RenderHarness::library(), $preset) ?? throw new RuntimeException("{$component} has no site content.");

    return ($site['render'])(RenderHarness::make($site['options'])->engine);
}

// Pre:  $html is rendered markup
// Post: returns its comparison form, one token per line: every tag (comments included) and every text run,
//       whitespace runs collapsed to one space and trimmed, blank text dropped; the preview counter's block
//       ids inside fl-<component>-… ids (p1, p2, …) become 'pN', and the year of a copyright line ('© 2026')
//       'YYYY', since the footer prints the render's year
function fl_gd_normalize(string $html): string
{
    $html = (string) preg_replace('/\b(fl-[a-z0-9-]*?-)p\d+(?=-)/', '$1pN', $html);
    $html = (string) preg_replace('/©\s*\d{4}\b/u', '© YYYY', $html);
    preg_match_all('/<!--.*?-->|<[!\/?]?[A-Za-z](?:[^>"\']|"[^"]*"|\'[^\']*\')*>|[^<]+|</s', $html, $tokens);
    $lines = [];
    foreach ($tokens[0] as $token) {
        $token = trim((string) preg_replace('/\s+/', ' ', $token));
        if ($token !== '') {
            $lines[] = $token;
        }
    }

    return implode("\n", $lines) . "\n";
}

// Pre:  $key is a case key ('<component>/<handle>.<mode>')
// Post: returns the golden file of the case
function fl_gd_path(string $key): string
{
    return fl_gd_dir() . "/{$key}.html";
}

// Pre:  none
// Post: returns every golden file under fl_gd_dir() as a case key, sorted
function fl_gd_files(): array
{
    $keys = [];
    if (is_dir(fl_gd_dir())) {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(fl_gd_dir(), FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if ($file->isFile() && str_ends_with($file->getFilename(), '.html')) {
                $keys[] = substr($file->getPathname(), strlen(fl_gd_dir()) + 1, -strlen('.html'));
            }
        }
    }
    sort($keys, SORT_STRING);

    return $keys;
}

describe('render goldens', function () {
    it('renders as its golden', function (string $component, string $handle, string $mode) {
        $key = "{$component}/{$handle}.{$mode}";
        $path = fl_gd_path($key);
        $actual = fl_gd_normalize(fl_gd_render($component, $handle, $mode));

        if (fl_gd_updating()) {
            if (!is_dir(dirname($path))) {
                mkdir(dirname($path), 0775, true);
            }
            file_put_contents($path, $actual);
            expect(file_get_contents($path))->toBe($actual);

            return;
        }
        if (!is_file($path)) {
            $this->fail("The golden tests/golden/v2/{$key}.html is missing. Create it from the current render with: " . FL_GD_UPDATE_COMMAND);
        }

        expect($actual)->toBe(fl_gd_normalize((string) file_get_contents($path)), "{$key} differs from tests/golden/v2/{$key}.html. If the change is intended, rewrite the goldens with " . FL_GD_UPDATE_COMMAND . ' and review the diff.');
    })->with(fl_gd_cases());

    it('covers every shipped preset in preview mode, and keeps no golden without a case', function () {
        $cases = fl_gd_cases();
        $presets = ShippedPresetSource::shipped()->all();
        $orphans = array_values(array_diff(fl_gd_files(), array_keys($cases)));

        if (fl_gd_updating()) {
            foreach ($orphans as $key) {
                unlink(fl_gd_path($key));
            }
            $orphans = array_values(array_diff(fl_gd_files(), array_keys($cases)));
        }

        expect(count($presets))->toBe(90)
            ->and(count(array_filter($cases, static fn (array $case): bool => $case[2] === RenderEngine::MODE_PREVIEW)))->toBe(count($presets))
            ->and($orphans)->toBe([], 'Goldens no case renders (a preset was removed or renamed): delete them with ' . FL_GD_UPDATE_COMMAND . '.');
    });
});

describe('fl_gd_normalize()', function () {
    it('collapses whitespace into one token per line and drops blank text', function () {
        expect(fl_gd_normalize("<div  class=\"a\n\tb\">\n  Hello\n  <b>world</b> !\n</div>\n\n"))
            ->toBe("<div class=\"a b\">\nHello\n<b>\nworld\n</b>\n!\n</div>\n")
            ->and(fl_gd_normalize('<div class="a b">Hello <b>world</b>!</div>'))->toBe(fl_gd_normalize("<div class=\"a  b\">\nHello\n<b>world</b>\n!</div>"));
    });

    it('keeps a > inside a quoted attribute in its tag, and comments whole', function () {
        expect(fl_gd_normalize('<a x-on:click="open = n > 1" title=\'1 > 0\'>Go</a><!-- a > b -->'))
            ->toBe("<a x-on:click=\"open = n > 1\" title='1 > 0'>\nGo\n</a>\n<!-- a > b -->\n");
    });

    it('replaces the year of a copyright line, and no other number', function () {
        expect(fl_gd_normalize('<p>© 2026 Acme. All rights reserved. 2026</p>'))->toBe("<p>\n© YYYY Acme. All rights reserved. 2026\n</p>\n");
    });

    it('replaces the preview counter in block ids, and only there', function () {
        expect(fl_gd_normalize('<button id="fl-faqs-p12-heading-1" aria-controls="fl-faqs-p12-panel-1"></button><ul id="fl-nav-p3-sub-2" class="p-4 pt-2"></ul><div id="fl-faqs-100-heading-1"></div>'))
            ->toBe("<button id=\"fl-faqs-pN-heading-1\" aria-controls=\"fl-faqs-pN-panel-1\">\n</button>\n<ul id=\"fl-nav-pN-sub-2\" class=\"p-4 pt-2\">\n</ul>\n<div id=\"fl-faqs-100-heading-1\">\n</div>\n");
    });
});
