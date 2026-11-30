<?php

// Every docs/ path a tracked file cites exists: in the public tree, or under docs/internal/, the makers' records in a
// private repository cloned there (ignored by this one, so its paths are checked only where it is cloned). What a user
// reads (the product skills, the designers' Figma skills, the guide's pages, the README, the changelog and the packages
// the importer and Structure mode generate) cites no record.

require_once __DIR__ . '/Support/tracked.php';

const FL_CITATION = '~(?<![\w./-])docs/[\w./-]*\w\.(?:md|json|html|js|mjs)~';

// Pre:  $path is a repo-relative tracked path
// Post: returns whether a user of the plugin reads the file
function fl_citation_reader_facing(string $path): bool
{
    return str_starts_with($path, 'docs/claude-skills/')
        || preg_match('~^docs/figma/claude-skills/(figma-prepare|figma-import)/~', $path) === 1
        || str_starts_with($path, 'docs/figma/figma-skills/')
        || (str_starts_with($path, 'docs/guide/') && $path !== 'docs/guide/OUTLINE.md')
        || in_array($path, ['README.md', 'CHANGELOG.md'], true)
        || preg_match('~^tests/fixtures/figma/[^/]+/expected/package/~', $path) === 1;
}

it('cites only docs that exist', function () {
    $internal = is_dir(FL_REPO_ROOT . '/docs/internal');
    $missing = [];
    foreach (fl_tracked_texts() as $path => $text) {
        preg_match_all(FL_CITATION, $text, $matches);
        foreach (array_unique($matches[0]) as $cited) {
            if (!file_exists(FL_REPO_ROOT . '/' . $cited) && ($internal || !str_starts_with($cited, 'docs/internal/'))) {
                $missing[] = "{$path}: {$cited}";
            }
        }
    }

    expect(count(fl_tracked_texts()))->toBeGreaterThan(1000)
        ->and($missing)->toBe([]);
});

it('keeps the makers\' records out of what a user reads', function () {
    $cites = [];
    foreach (fl_tracked_texts() as $path => $text) {
        if (fl_citation_reader_facing($path) && str_contains($text, 'docs/internal/')) {
            $cites[] = $path;
        }
    }

    expect($cites)->toBe([]);
});
