<?php

use celo4ever\fieldslibrary\animation\Snippet;

// The corpus of real scenes (docs/specs/ANIMATIONS.md § Contract): Claude's scenes as a person pastes them, and scenes
// written to the contract for the techniques the others lack. Each is accepted, reads back the same, raises the issues
// its scene.json declares, and writes back as its golden; a scene that misses one declares the cause («known»), as an
// importer fixture does. FL_UPDATE_GOLDENS=1 rewrites the goldens.

require_once __DIR__ . '/support.php';

// Pre:  $parsed is Snippet::parse()'s
// Post: returns the scene as the sanitizer writes it back, its HTML then its CSS
function fl_corpus_written(array $parsed): string
{
    return $parsed['html'] . "\n<style>\n" . $parsed['css'] . "\n</style>\n";
}

it('holds the study artifact\'s nine scenes, the owner\'s Grow and a scene per technique', function () {
    expect(array_keys(fl_corpus()))->toBe(['blank-preset', 'browser-presets', 'css-shapes', 'dialog', 'grow', 'libraries', 'module-tree', 'palette', 'pipeline', 'svg-gradient-mask', 'text-typing', 'trash-row', 'widget-tabs']);
});

it('accepts each scene whole, reads it back the same, raises the issues it declares and writes it back as its golden', function (string $paste, array $meta) {
    if (is_string($meta['known'] ?? null)) {
        $this->markTestSkipped($meta['known']);
    }
    $parsed = Snippet::parse($paste);
    $again = Snippet::parse(fl_corpus_written($parsed));
    $golden = FL_CORPUS . "/{$meta['name']}/expected.html";
    if (getenv('FL_UPDATE_GOLDENS') === '1') {
        file_put_contents($golden, fl_corpus_written($parsed));
    }

    expect($parsed['tooLong'])->toBeNull()
        ->and($parsed['html'])->toContain('<')
        ->and($parsed['removed'])->toBe($meta['issues'])
        ->and($again['html'])->toBe($parsed['html'])
        ->and($again['css'])->toBe($parsed['css'])
        ->and(is_file($golden))->toBeTrue("{$meta['name']}: run with FL_UPDATE_GOLDENS=1")
        ->and(fl_corpus_written($parsed))->toBe((string) file_get_contents($golden));
})->with(fl_corpus());
