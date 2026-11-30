<?php

// The corpus of real scenes (docs/specs/ANIMATIONS.md § Contract), shared by CorpusTest and the fidelity bench
// (tests/e2e/scripts/animation-bench.mjs).

const FL_CORPUS = __DIR__ . '/../fixtures/animation/corpus';

// Pre:  none
// Post: returns name => [paste, scene.json] of every corpus scene, by name: its scene.html, followed by the style sheet
//       its scene.json names (a page's sheet that several scenes share), as a person pastes them together
function fl_corpus(): array
{
    $scenes = [];
    foreach (glob(FL_CORPUS . '/*/scene.json') ?: [] as $file) {
        $meta = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        $paste = (string) file_get_contents(dirname($file) . '/scene.html');
        if (is_string($meta['styles'] ?? null)) {
            $paste .= "<style>\n" . file_get_contents(FL_CORPUS . '/' . $meta['styles']) . "</style>\n";
        }
        $scenes[$meta['name']] = [$paste, $meta];
    }
    ksort($scenes);

    return $scenes;
}
