<?php

// figma-prepare's notes to the designer (docs/figma/claude-skills/figma-prepare/references/designer-notes.md) compare a
// design's motion and type with the plugin's defaults, and state those numbers once, in two tables. Each table equals
// the defaults a site with no saved Brand runs on (BrandTiming::DEFAULTS, BrandModel::defaults()), so a default the
// library changes fails here until the skill says the same.

use celo4ever\fieldslibrary\brand\BrandModel;
use celo4ever\fieldslibrary\brand\BrandTiming;

// Pre:  $heading is the text of one of designer-notes.md's «## » headings
// Post: returns the rows of the table under that heading, each its cells trimmed, its header and divider left out;
//       [] when the file, the heading or the table is missing
function fl_dn_table(string $heading): array
{
    $file = (string) @file_get_contents(dirname(__DIR__, 2) . '/docs/figma/claude-skills/figma-prepare/references/designer-notes.md');
    if (preg_match('/^## ' . preg_quote($heading, '/') . '\n(.*?)(?=^## |\z)/ms', $file, $section) !== 1) {
        return [];
    }
    preg_match_all('/^\|(.+)\|$/m', $section[1], $lines);

    return array_values(array_map(
        static fn (string $line): array => array_map('trim', explode('|', $line)),
        array_slice($lines[1], 2),
    ));
}

// Pre:  $cell is a duration cell, «120 ms»
// Post: returns its milliseconds; null for any other text
function fl_dn_ms(string $cell): ?int
{
    return preg_match('/^(\d+) ms$/D', $cell, $m) === 1 ? (int) $m[1] : null;
}

it('states the Brand timing a site starts with, every token once', function () {
    $keys = ['Fast' => 'fast', 'Base' => 'base', 'Slow' => 'slow', 'Page' => 'page', 'Ease out' => 'easeOut', 'Ease in and out' => 'easeInOut', 'Stagger' => 'stagger', 'Stagger span' => 'staggerSpan'];
    $stated = [];
    foreach (fl_dn_table("The plugin's default timing") as [$token, $default]) {
        $key = $keys[$token] ?? $token;
        $stated[$key] = in_array($key, BrandTiming::DURATIONS, true) ? fl_dn_ms($default) : trim($default, '`');
    }

    expect($stated)->toBe(BrandTiming::DEFAULTS);
});

it('offers a design only the stagger steps a preset can take', function () {
    $row = array_values(array_filter(fl_dn_table("The plugin's default timing"), static fn (array $cells): bool => $cells[0] === 'Stagger'));
    preg_match_all('/\d+/', $row[0][2] ?? '', $steps);
    $steps = array_map('intval', $steps[0]);

    expect($steps)->not->toBe([])
        ->and(array_diff($steps, BrandTiming::STAGGER_STEPS))->toBe([])
        ->and($steps)->toContain(BrandTiming::DEFAULTS['stagger']);
});

it("states the default Brand's text styles, their size, line height and letter spacing", function () {
    $defaults = array_map(static fn (array $style): array => [
        $style['slug'],
        $style['sizes']['base'] . ' px',
        (string) $style['lineHeights']['base'],
        $style['letterSpacings']['base'] . 'em',
    ], BrandModel::defaults()['textStyles']);
    $stated = array_map(static fn (array $cells): array => [trim($cells[0], '`'), $cells[1], $cells[2], trim($cells[3], '`')], fl_dn_table("The default Brand's type"));

    expect($stated)->toBe($defaults);
});

it("says the default Brand's text styles are upright and in one family only while they are", function () {
    $file = (string) file_get_contents(dirname(__DIR__, 2) . '/docs/figma/claude-skills/figma-prepare/references/designer-notes.md');
    $styles = BrandModel::defaults()['textStyles'];

    expect(str_contains($file, 'Every style is upright, in one family.'))->toBeTrue()
        ->and(array_unique(array_column($styles, 'italic')))->toBe([false])
        ->and(count(array_unique(array_column($styles, 'font'))))->toBe(1);
});

it("gives a prototype's actions the roles listMotion gives them, and names the two passes snippets.js defines", function () {
    $references = dirname(__DIR__, 2) . '/docs/figma/claude-skills/figma-prepare/references';
    $snippets = (string) file_get_contents("{$references}/snippets.js");
    $notes = (string) file_get_contents("{$references}/designer-notes.md");
    preg_match('/^const MOTION_ROLES = \[(.*)\];$/m', $snippets, $declared);
    preg_match_all("/'([^']+)'/", $declared[1] ?? '', $roles);
    $stated = array_map(static fn (array $cells): string => trim($cells[0], '`'), fl_dn_table('How to read the design'));

    expect($roles[1])->not->toBe([])
        ->and($stated)->toBe([...$roles[1], 'null']);
    foreach (['listMotion', 'listType'] as $pass) {
        expect($notes)->toContain("`{$pass}(ids)`")
            ->and($snippets)->toContain("const {$pass} = async ids => {");
    }
});
