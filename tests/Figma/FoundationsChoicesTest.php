<?php

use celo4ever\fieldslibrary\brand\FoundationsMerge;
use celo4ever\fieldslibrary\console\controllers\FigmaController;

// figma/foundations --take, --keep and --drop (docs/specs/BRAND-TOKENS.md §5): each names rows of a load by their key, a
// prefix of keys or all, and FigmaController::choices() turns them into the choices FoundationsMerge::apply() takes.
// Only the rows that differ are named. A prefix or all names the rows that take the choice
// (FoundationsMerge::choicesFor()); a key names its row whatever the choice, so the load refuses what it cannot do.

// Pre:  none
// Post: returns the rows of a load in FoundationsMerge::rows()' shape, one of each status and a library name removed
//       in Figma, by key
function fl_fch_rows(): array
{
    $rows = [
        'color:navy-bg' => FoundationsMerge::NEW,
        'color:primary-500' => FoundationsMerge::CHANGED_FIGMA,
        'color:neutral-50' => FoundationsMerge::SAME,
        'spacing:md' => FoundationsMerge::CHANGED_BRAND,
        'textStyle:body-md.font' => FoundationsMerge::BOTH,
        'textStyle:body-md.weight' => FoundationsMerge::CHANGED_FIGMA,
        'textStyle:body-md.sizes' => FoundationsMerge::SAME,
        'radius:pill' => FoundationsMerge::REMOVED,
        'radius:md' => FoundationsMerge::REMOVED,
    ];

    return array_map(static function (string $key, string $status): array {
        preg_match('/^([a-zA-Z]+):([^.]+)(?:\.(.+))?$/', $key, $m);

        return ['key' => $key, 'kind' => $m[1], 'slug' => $m[2], 'field' => $m[3] ?? null, 'status' => $status, 'figmaHas' => $status !== FoundationsMerge::REMOVED, 'bound' => $status !== FoundationsMerge::NEW];
    }, array_keys($rows), $rows);
}

// Pre:  $flags maps take, keep and remove to a flag's value (null when not given)
// Post: returns choices() of fl_fch_rows() for them
function fl_fch_choices(array $flags): array
{
    return FigmaController::choices(fl_fch_rows(), $flags + ['take' => null, 'keep' => null, 'remove' => null]);
}

it('chooses nothing when no flag is given', function () {
    expect(fl_fch_choices([]))->toBe(['choices' => [], 'errors' => []]);
});

it('names a row by its key, each item of a comma-separated list trimmed', function () {
    expect(fl_fch_choices(['take' => ' textStyle:body-md.font , spacing:md ']))->toBe([
        'choices' => ['textStyle:body-md.font' => 'take', 'spacing:md' => 'take'],
        'errors' => [],
    ]);
});

it('names every row of a kind by the kind, and every field of a text style by its key, the rows that are the same left out', function () {
    expect(fl_fch_choices(['keep' => 'color'])['choices'])->toBe(['color:navy-bg' => 'keep', 'color:primary-500' => 'keep'])
        ->and(fl_fch_choices(['take' => 'textStyle:body-md'])['choices'])->toBe(['textStyle:body-md.font' => 'take', 'textStyle:body-md.weight' => 'take']);
});

it('names with all every row that differs and takes the choice: every one to keep, those the file has to take', function () {
    expect(array_keys(fl_fch_choices(['keep' => 'all'])['choices']))->toBe(['color:navy-bg', 'color:primary-500', 'spacing:md', 'textStyle:body-md.font', 'textStyle:body-md.weight', 'radius:pill', 'radius:md'])
        ->and(array_keys(fl_fch_choices(['take' => 'all'])['choices']))->toBe(['color:navy-bg', 'color:primary-500', 'spacing:md', 'textStyle:body-md.font', 'textStyle:body-md.weight']);
});

it('drops with all or a prefix only the rows removed in Figma that are no library name', function () {
    expect(fl_fch_choices(['remove' => 'all']))->toBe(['choices' => ['radius:pill' => 'remove'], 'errors' => []])
        ->and(fl_fch_choices(['remove' => 'radius']))->toBe(['choices' => ['radius:pill' => 'remove'], 'errors' => []])
        ->and(fl_fch_choices(['take' => 'radius']))->toBe(['choices' => [], 'errors' => ['--take=radius names no row of this load that differs.']]);
});

it('names a row by its key whatever the choice, for the load to refuse what the row cannot take', function () {
    expect(fl_fch_choices(['remove' => 'color:primary-500']))->toBe(['choices' => ['color:primary-500' => 'remove'], 'errors' => []])
        ->and(fl_fch_choices(['remove' => 'radius:md']))->toBe(['choices' => ['radius:md' => 'remove'], 'errors' => []])
        ->and(fl_fch_choices(['take' => 'radius:pill']))->toBe(['choices' => ['radius:pill' => 'take'], 'errors' => []]);
});

it('refuses a flag that names no row that differs: an unknown key, a row that is the same, a slug cut short', function (string $item) {
    expect(fl_fch_choices(['take' => $item])['errors'])->toBe(["--take={$item} names no row of this load that differs."]);
})->with(['color:nope', 'color:neutral-50', 'textStyle:body']);

it('takes all naming nothing as no error, when every row is the same', function () {
    $same = [['key' => 'color:neutral-50', 'status' => FoundationsMerge::SAME]];

    expect(FigmaController::choices($same, ['take' => 'all', 'keep' => null, 'remove' => null]))->toBe(['choices' => [], 'errors' => []]);
});

it('refuses a row two flags name, naming both', function () {
    expect(fl_fch_choices(['take' => 'color', 'keep' => 'color:navy-bg'])['errors'])->toBe(['color:navy-bg is named by --take and --keep.'])
        ->and(fl_fch_choices(['take' => 'radius:pill', 'remove' => 'all'])['errors'])->toBe(['radius:pill is named by --take and --drop.']);
});

it('accepts a row named twice by the same flag', function () {
    expect(fl_fch_choices(['keep' => 'color,color:navy-bg']))->toBe(['choices' => ['color:navy-bg' => 'keep', 'color:primary-500' => 'keep'], 'errors' => []]);
});
