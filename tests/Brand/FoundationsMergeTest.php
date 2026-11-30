<?php

use celo4ever\fieldslibrary\brand\BrandModel;
use celo4ever\fieldslibrary\brand\FoundationsMerge;
use celo4ever\fieldslibrary\brand\TextStyles;
use celo4ever\fieldslibrary\helpers\StableUid;
use celo4ever\fieldslibrary\tests\Brand\Support\BrandEdits;

require_once __DIR__ . '/Support/foundations.php';

// A Figma file's foundations poured into the Brand (docs/specs/BRAND-TOKENS.md §5): one row per token, its status against
// the Brand and the file as last loaded, the choices written, and the file kept as the Brand's source.

// Pre:  $rows are FoundationsMerge::rows()
// Post: returns the row of $key, or null
function fl_fm_row(array $rows, string $key): ?array
{
    foreach ($rows as $row) {
        if ($row['key'] === $key) {
            return $row;
        }
    }

    return null;
}

// Pre:  $rows are FoundationsMerge::rows()
// Post: returns key => status of every row that is not the same
function fl_fm_differ(array $rows): array
{
    $differ = [];
    foreach ($rows as $row) {
        if ($row['status'] !== FoundationsMerge::SAME) {
            $differ[$row['key']] = $row['status'];
        }
    }

    return $differ;
}

// Pre:  none
// Post: returns the default Brand loaded once from fl_fs_file()
function fl_fm_loaded(): array
{
    return FoundationsMerge::firstLoad(BrandModel::defaults(), fl_fs_file());
}

// Pre:  $colors replaces fl_fs_file()'s colours
// Post: returns fl_fs_file() with those colours
function fl_fm_file_with_colors(array $colors): array
{
    return array_replace(fl_fs_file(), ['colors' => $colors]);
}

describe('the status of a row', function () {
    it('is new for a token the file has and the Brand does not, taken by default', function () {
        $row = fl_fm_row(FoundationsMerge::rows(BrandModel::defaults(), fl_fs_file()), 'color:navy-bg');

        expect($row)->toMatchArray(['kind' => 'color', 'slug' => 'navy-bg', 'field' => null, 'figma' => '#000080', 'brand' => null, 'base' => null, 'status' => FoundationsMerge::NEW, 'default' => FoundationsMerge::TAKE]);
    });

    it('is changed in Figma for a token the file changed since the last load and the Brand did not, taken by default', function () {
        $file = fl_fm_file_with_colors([fl_fs_color('primary-500', '#112233', 'primary/500'), fl_fs_color('navy-bg', '#0000aa', 'navy/bg')]);

        $row = fl_fm_row(FoundationsMerge::rows(fl_fm_loaded(), $file), 'color:navy-bg');

        expect($row)->toMatchArray(['figma' => '#0000aa', 'brand' => '#000080', 'base' => '#000080', 'status' => FoundationsMerge::CHANGED_FIGMA, 'default' => FoundationsMerge::TAKE]);
    });

    it('is changed in Figma for a token the Brand had before it was ever loaded, with the Brand\'s value as its base', function () {
        $row = fl_fm_row(FoundationsMerge::rows(BrandModel::defaults(), fl_fs_file()), 'color:primary-500');

        expect($row)->toMatchArray(['figma' => '#112233', 'brand' => '#5558e6', 'base' => '#5558e6', 'status' => FoundationsMerge::CHANGED_FIGMA, 'default' => FoundationsMerge::TAKE]);
    });

    it('is changed in the Brand for a token the Brand edited since the last load and the file did not, kept by default', function () {
        $edited = BrandEdits::set(fl_fm_loaded(), 'colors', 'navy-bg', ['hex' => '#101010']);

        $row = fl_fm_row(FoundationsMerge::rows($edited, fl_fs_file()), 'color:navy-bg');

        expect($row)->toMatchArray(['figma' => '#000080', 'brand' => '#101010', 'base' => '#000080', 'status' => FoundationsMerge::CHANGED_BRAND, 'default' => FoundationsMerge::KEEP]);
    });

    it('is changed in the Brand for one field of a text style, the others the same', function () {
        $edited = BrandEdits::set(fl_fm_loaded(), 'textStyles', 'h1', ['letterSpacings' => ['base' => 0]]);

        expect(fl_fm_differ(FoundationsMerge::rows($edited, fl_fs_file())))->toBe(['textStyle:h1.letterSpacings' => FoundationsMerge::CHANGED_BRAND])
            ->and(fl_fm_row(FoundationsMerge::rows($edited, fl_fs_file()), 'textStyle:h1.letterSpacings'))->toMatchArray(['figma' => ['base' => -0.01], 'brand' => ['base' => 0], 'base' => ['base' => -0.01]]);
    });

    it('is changed in the Brand for a token the Brand deleted and the file kept, so keeping leaves it deleted', function () {
        $deleted = fl_fm_loaded();
        $deleted['colors'] = array_values(array_filter($deleted['colors'], static fn (array $c): bool => $c['slug'] !== 'navy-bg'));

        $row = fl_fm_row(FoundationsMerge::rows($deleted, fl_fs_file()), 'color:navy-bg');
        $applied = FoundationsMerge::apply($deleted, fl_fs_file(), []);

        expect($row)->toMatchArray(['figma' => '#000080', 'brand' => null, 'status' => FoundationsMerge::CHANGED_BRAND, 'default' => FoundationsMerge::KEEP])
            ->and(BrandModel::entry($applied['model'], 'colors', 'navy-bg'))->toBeNull();
    });

    it('is both for a token the file and the Brand changed apart, with no default', function () {
        $edited = BrandEdits::set(fl_fm_loaded(), 'colors', 'navy-bg', ['hex' => '#101010']);
        $file = fl_fm_file_with_colors([fl_fs_color('primary-500', '#112233', 'primary/500'), fl_fs_color('navy-bg', '#0000aa', 'navy/bg')]);

        $row = fl_fm_row(FoundationsMerge::rows($edited, $file), 'color:navy-bg');

        expect($row)->toMatchArray(['figma' => '#0000aa', 'brand' => '#101010', 'base' => '#000080', 'status' => FoundationsMerge::BOTH, 'default' => null]);
    });

    it('is removed in Figma for a token of the last load the file no longer has, kept by default', function () {
        $file = fl_fm_file_with_colors([fl_fs_color('primary-500', '#112233', 'primary/500')]);

        $row = fl_fm_row(FoundationsMerge::rows(fl_fm_loaded(), $file), 'color:navy-bg');

        expect($row)->toMatchArray(['figma' => null, 'brand' => '#000080', 'base' => '#000080', 'status' => FoundationsMerge::REMOVED, 'default' => FoundationsMerge::KEEP]);
    });

    it('is the same for a token equal in the file and the Brand', function () {
        $row = fl_fm_row(FoundationsMerge::rows(fl_fm_loaded(), fl_fs_file()), 'color:navy-bg');

        expect($row)->toMatchArray(['figma' => '#000080', 'brand' => '#000080', 'status' => FoundationsMerge::SAME, 'default' => FoundationsMerge::KEEP]);
    });

    it('has one default choice per status, none for both', function () {
        expect(FoundationsMerge::DEFAULTS)->toBe([
            FoundationsMerge::NEW => FoundationsMerge::TAKE,
            FoundationsMerge::CHANGED_FIGMA => FoundationsMerge::TAKE,
            FoundationsMerge::CHANGED_BRAND => FoundationsMerge::KEEP,
            FoundationsMerge::BOTH => null,
            FoundationsMerge::REMOVED => FoundationsMerge::KEEP,
            FoundationsMerge::SAME => FoundationsMerge::KEEP,
        ]);
    });

    it('is one row per field of a text style the file and the Brand both have, keyed <kind>:<slug>.<field>', function () {
        $keys = array_column(array_filter(FoundationsMerge::rows(BrandModel::defaults(), fl_fs_file()), static fn (array $row): bool => $row['slug'] === 'h1'), 'key');

        expect($keys)->toBe(array_map(static fn (string $field): string => "textStyle:h1.{$field}", FoundationsMerge::STYLE_FIELDS));
    });
});

describe('a second load of the same file', function () {
    it('gives only same rows', function () {
        expect(fl_fm_differ(FoundationsMerge::rows(fl_fm_loaded(), fl_fs_file())))->toBe([]);
    });

    it('gives only same rows after the Brand went through Project Config', function () {
        $stored = BrandModel::fromConfig(BrandModel::toConfig(fl_fm_loaded()));

        expect(fl_fm_differ(FoundationsMerge::rows($stored, fl_fs_file())))->toBe([]);
    });
});

describe('apply()', function () {
    it('writes each row\'s choice, its default where none is given, and the file as the Brand\'s source', function () {
        $file = fl_fm_file_with_colors([fl_fs_color('primary-500', '#223344', 'primary/500'), fl_fs_color('navy-bg', '#0000aa', 'navy/bg')]);

        $applied = FoundationsMerge::apply(fl_fm_loaded(), $file, ['color:navy-bg' => FoundationsMerge::KEEP], ['fingerprint' => 'fp-2', 'loadedAt' => '2026-11-18T10:00:00Z']);

        expect($applied['errors'])->toBe([])
            ->and(BrandEdits::hex($applied['model'], 'primary-500'))->toBe('#223344')
            ->and(BrandEdits::hex($applied['model'], 'navy-bg'))->toBe('#000080')
            ->and($applied['model']['source'])->toMatchArray(['fileKey' => 'k1', 'fileName' => 'Test file', 'exportedAt' => '2026-11-01', 'fingerprint' => 'fp-2', 'loadedAt' => '2026-11-18T10:00:00Z'])
            ->and($applied['model']['source']['foundations'])->toBe(array_diff_key($file, ['source' => true]));
    });

    it('takes a both row when it is chosen', function () {
        $edited = BrandEdits::set(fl_fm_loaded(), 'colors', 'navy-bg', ['hex' => '#101010']);
        $file = fl_fm_file_with_colors([fl_fs_color('primary-500', '#112233', 'primary/500'), fl_fs_color('navy-bg', '#0000aa', 'navy/bg')]);

        $applied = FoundationsMerge::apply($edited, $file, ['color:navy-bg' => FoundationsMerge::TAKE]);

        expect($applied['errors'])->toBe([])
            ->and(BrandEdits::hex($applied['model'], 'navy-bg'))->toBe('#0000aa');
    });

    it('removes a token removed in Figma when it is chosen, and keeps it as the Brand\'s own otherwise', function () {
        $file = fl_fm_file_with_colors([fl_fs_color('primary-500', '#112233', 'primary/500')]);

        $removed = FoundationsMerge::apply(fl_fm_loaded(), $file, ['color:navy-bg' => FoundationsMerge::REMOVE])['model'];
        $kept = FoundationsMerge::apply(fl_fm_loaded(), $file, [])['model'];

        expect(BrandModel::entry($removed, 'colors', 'navy-bg'))->toBeNull()
            ->and(BrandEdits::hex($kept, 'navy-bg'))->toBe('#000080')
            ->and(fl_fm_row(FoundationsMerge::rows($kept, $file), 'color:navy-bg'))->toBeNull();
    });

    it('refuses a both row without a choice and returns the Brand unchanged', function () {
        $edited = BrandEdits::set(fl_fm_loaded(), 'colors', 'navy-bg', ['hex' => '#101010']);
        $file = fl_fm_file_with_colors([fl_fs_color('primary-500', '#223344', 'primary/500'), fl_fs_color('navy-bg', '#0000aa', 'navy/bg')]);

        $applied = FoundationsMerge::apply($edited, $file, []);

        expect($applied['errors'])->toBe(['color:navy-bg changed both in Figma and in the Brand: choose take or keep.'])
            ->and($applied['model'])->toBe($edited);
    });

    it('refuses to remove a row that was not removed in Figma', function () {
        $applied = FoundationsMerge::apply(BrandModel::defaults(), fl_fs_file(), ['color:navy-bg' => FoundationsMerge::REMOVE]);

        expect($applied['errors'])->toBe(['color:navy-bg (new) cannot be “remove”.'])
            ->and($applied['model'])->toBe(BrandModel::defaults());
    });

    it('refuses to take a row the file no longer has', function () {
        $file = fl_fm_file_with_colors([fl_fs_color('primary-500', '#112233', 'primary/500')]);

        $applied = FoundationsMerge::apply(fl_fm_loaded(), $file, ['color:navy-bg' => FoundationsMerge::TAKE]);

        expect($applied['errors'])->toBe(['color:navy-bg (removed) cannot be “take”.'])
            ->and($applied['model'])->toBe(fl_fm_loaded());
    });

    it('refuses a choice that is none of take, keep and remove', function () {
        $applied = FoundationsMerge::apply(BrandModel::defaults(), fl_fs_file(), ['color:navy-bg' => 'replace']);

        expect($applied['errors'])->toBe(['color:navy-bg (new) cannot be “replace”.']);
    });

    it('refuses to remove one of the library\'s names, which every Brand keeps', function () {
        $file = fl_fm_file_with_colors([fl_fs_color('navy-bg', '#000080', 'navy/bg')]);

        $applied = FoundationsMerge::apply(fl_fm_loaded(), $file, ['color:primary-500' => FoundationsMerge::REMOVE]);

        expect(fl_fm_row($applied['rows'], 'color:primary-500')['status'])->toBe(FoundationsMerge::REMOVED)
            ->and($applied['errors'])->toBe(['color:primary-500 is one of the library\'s names, which every Brand keeps.'])
            ->and($applied['model'])->toBe(fl_fm_loaded());
    });

    it('refuses a choice for a key that is no row of the load', function () {
        $applied = FoundationsMerge::apply(BrandModel::defaults(), fl_fs_file(), ['color:teal' => FoundationsMerge::TAKE]);

        expect($applied['errors'])->toBe(['color:teal is no row of this load.'])
            ->and($applied['model'])->toBe(BrandModel::defaults());
    });
});

describe('firstLoad()', function () {
    it('writes every row\'s default and the file as the source, with no fingerprint or load time', function () {
        $loaded = FoundationsMerge::firstLoad(BrandModel::defaults(), fl_fs_file());

        expect(BrandEdits::hex($loaded, 'primary-500'))->toBe('#112233')
            ->and(BrandModel::entry($loaded, 'textStyles', 'h1'))->toMatchArray(['font' => 'manrope', 'weight' => 700, 'lineHeightUnit' => 'percent', 'sizes' => ['base' => 36, 'lg' => 56], 'lineHeights' => ['base' => 1.1], 'letterSpacings' => ['base' => -0.01]])
            ->and(BrandModel::values($loaded, 'spacing')['lg'])->toBe('24px')
            ->and(BrandModel::values($loaded, 'radius')['md'])->toBe('8px')
            ->and($loaded['layout']['sectionMax'])->toBe('1200px')
            ->and($loaded['source'])->toBe(['fileKey' => 'k1', 'fileName' => 'Test file', 'exportedAt' => '2026-11-01', 'fingerprint' => null, 'loadedAt' => null, 'foundations' => array_diff_key(fl_fs_file(), ['source' => true])]);
    });

    it('keeps the Brand\'s value of a both row', function () {
        $edited = BrandEdits::set(fl_fm_loaded(), 'colors', 'navy-bg', ['hex' => '#101010']);
        $file = fl_fm_file_with_colors([fl_fs_color('primary-500', '#112233', 'primary/500'), fl_fs_color('navy-bg', '#0000aa', 'navy/bg')]);

        expect(BrandEdits::hex(FoundationsMerge::firstLoad($edited, $file), 'navy-bg'))->toBe('#101010');
    });

    it('leaves a token the file cannot give and loads the rest', function () {
        $file = fl_fm_file_with_colors([fl_fs_color('white', '#fafafa'), fl_fs_color('navy-bg', '#000080', 'navy/bg')]);

        $loaded = FoundationsMerge::firstLoad(BrandModel::defaults(), $file);

        expect(BrandModel::entry($loaded, 'colors', 'white'))->toBeNull()
            ->and(BrandEdits::hex($loaded, 'navy-bg'))->toBe('#000080');
    });

    it('gives a file\'s text mark a uid from its slug, its font a Brand font\'s slug', function () {
        $mark = BrandModel::entry(fl_fm_loaded(), 'marks', 'accent');

        expect($mark)->toMatchArray(['uid' => StableUid::forPreset('brand-mark', 'accent'), 'name' => 'Accent', 'color' => 'primary-500', 'fill' => null, 'font' => 'manrope', 'weight' => 700, 'italic' => false, 'letterSpacing' => 0, 'size' => null]);
    });

    it('gives a new text style Figma\'s name, and body-md\'s sizes when the file gives it none', function () {
        $file = fl_fs_section(['textStyles' => [fl_fs_style('eyebrow', 'Labels / Eyebrow', 'Inter', null, ['case' => 'uppercase'])]]);

        $style = BrandModel::entry(FoundationsMerge::firstLoad(BrandModel::defaults(), $file), 'textStyles', 'eyebrow');

        expect($style)->toMatchArray(['name' => 'Labels / Eyebrow', 'font' => 'principal', 'case' => 'uppercase', 'sizes' => ['base' => 16]]);
    });

    it('keeps a library text style\'s sizes when the file\'s style has no Font Size variable', function () {
        $file = fl_fs_section(['textStyles' => [fl_fs_style('body-md', 'Body', 'Inter', null)]]);

        $loaded = FoundationsMerge::firstLoad(BrandModel::defaults(), $file);

        expect(BrandModel::entry($loaded, 'textStyles', 'body-md')['sizes'])->toBe(['base' => 16])
            ->and(TextStyles::declarations($loaded)['base'])->toHaveKey('--fl-text-body-md');
    });
});

describe('baseline()', function () {
    it('is null for a Brand that was never loaded from Figma', function () {
        expect(FoundationsMerge::baseline(BrandModel::defaults()))->toBeNull();
    });

    it('is the file as it was loaded, its source the file\'s', function () {
        expect(FoundationsMerge::baseline(fl_fm_loaded()))->toBe(fl_fs_file());
    });

    it('is the same file after the Brand went through Project Config', function () {
        expect(FoundationsMerge::baseline(BrandModel::fromConfig(BrandModel::toConfig(fl_fm_loaded()))))->toEqual(fl_fs_file());
    });

    it('keeps the file as loaded whatever the Brand edits afterwards', function () {
        $edited = BrandEdits::set(fl_fm_loaded(), 'colors', 'navy-bg', ['hex' => '#101010']);

        expect(FoundationsMerge::baseline($edited))->toBe(fl_fs_file());
    });
});

describe('provenance()', function () {
    it('is empty for a Brand never loaded from Figma', function () {
        expect(FoundationsMerge::provenance(BrandModel::defaults()))->toBe([]);
    });

    it('marks every token of the file as the file gave it after a load, the principal font alone among the fonts', function () {
        expect(FoundationsMerge::provenance(fl_fm_loaded()))->toBe([
            'font:principal' => 'figma',
            'color:primary-500' => 'figma',
            'color:navy-bg' => 'figma',
            'textStyle:h1' => 'figma',
            'textStyle:body-md' => 'figma',
            'spacing:lg' => 'figma',
            'radius:md' => 'figma',
            'layout:sectionMax' => 'figma',
            'mark:accent' => 'figma',
        ]);
    });

    it('marks a token edited when any of its fields differs from the file, a stop of a group the Brand turned off included', function () {
        $edited = BrandEdits::set(fl_fm_loaded(), 'colors', 'navy-bg', ['hex' => '#445566']);
        $edited = BrandEdits::set($edited, 'textStyles', 'h1', ['letterSpacings' => ['base' => 0.02]]);
        $edited = BrandEdits::set($edited, 'colorGroups', 'primary', ['enabled' => false]);
        $provenance = FoundationsMerge::provenance($edited);

        expect([$provenance['color:navy-bg'], $provenance['textStyle:h1'], $provenance['color:primary-500'], $provenance['textStyle:body-md']])->toBe(['edited', 'edited', 'edited', 'figma']);
    });

    it('leaves out a token the Brand dropped and one of its own, so both read as the Brand\'s', function () {
        $edited = fl_fm_loaded();
        $edited['colors'] = array_values(array_filter($edited['colors'], static fn (array $c): bool => $c['slug'] !== 'navy-bg'));
        $edited['colors'][] = ['slug' => 'own-teal', 'group' => null, 'hex' => '#008080', 'name' => 'Own teal'];
        $provenance = FoundationsMerge::provenance($edited);

        expect($provenance)->not->toHaveKey('color:navy-bg')
            ->and($provenance)->not->toHaveKey('color:own-teal')
            ->and($provenance['color:primary-500'])->toBe('figma');
    });
});

describe('edits()', function () {
    it('is empty for a Brand never loaded from Figma and for one still as its file gave it', function () {
        expect(FoundationsMerge::edits(BrandModel::defaults()))->toBe([])
            ->and(FoundationsMerge::edits(fl_fm_loaded()))->toBe([]);
    });

    it('lists each token the Brand changed after the load, the file\'s value then the Brand\'s', function () {
        $edited = BrandEdits::set(fl_fm_loaded(), 'colors', 'primary-500', ['hex' => '#445566']);
        $edited = BrandEdits::set($edited, 'textStyles', 'h1', ['letterSpacings' => ['base' => 0.02]]);

        expect(FoundationsMerge::edits($edited))->toBe([
            ['key' => 'color:primary-500', 'kind' => 'color', 'slug' => 'primary-500', 'field' => null, 'figma' => '#112233', 'brand' => '#445566'],
            ['key' => 'textStyle:h1.letterSpacings', 'kind' => 'textStyle', 'slug' => 'h1', 'field' => 'letterSpacings', 'figma' => ['base' => -0.01], 'brand' => ['base' => 0.02]],
        ]);
    });

    it('lists a colour group the file fills that the Brand turned off, since its stops then draw nothing', function () {
        $edited = BrandEdits::set(fl_fm_loaded(), 'colorGroups', 'primary', ['enabled' => false]);

        expect(FoundationsMerge::edits($edited))->toBe([['key' => 'colorGroup:primary', 'kind' => 'colorGroup', 'slug' => 'primary', 'field' => 'enabled', 'figma' => 'on', 'brand' => 'off']]);
    });

    it('lists a token of the file the Brand no longer has, its Brand value null', function () {
        $edited = fl_fm_loaded();
        $edited['colors'] = array_values(array_filter($edited['colors'], static fn (array $c): bool => $c['slug'] !== 'navy-bg'));

        expect(FoundationsMerge::edits($edited))->toBe([['key' => 'color:navy-bg', 'kind' => 'color', 'slug' => 'navy-bg', 'field' => null, 'figma' => '#000080', 'brand' => null]]);
    });
});

describe('figmaValues()', function () {
    it('is the Brand itself when nothing was edited, or when it was never loaded', function () {
        expect(FoundationsMerge::figmaValues(fl_fm_loaded()))->toBe(fl_fm_loaded())
            ->and(FoundationsMerge::figmaValues(BrandModel::defaults()))->toBe(BrandModel::defaults());
    });

    it('takes every edit back to the file\'s value, a removed token included, and keeps the source', function () {
        $edited = BrandEdits::set(fl_fm_loaded(), 'colors', 'primary-500', ['hex' => '#445566']);
        $edited = BrandEdits::set($edited, 'textStyles', 'h1', ['letterSpacings' => ['base' => 0.02]]);
        $edited['colors'] = array_values(array_filter($edited['colors'], static fn (array $c): bool => $c['slug'] !== 'navy-bg'));

        $figma = FoundationsMerge::figmaValues($edited);

        expect(BrandEdits::hex($figma, 'primary-500'))->toBe('#112233')
            ->and(BrandEdits::hex($figma, 'navy-bg'))->toBe('#000080')
            ->and(BrandModel::entry($figma, 'textStyles', 'h1')['letterSpacings'])->toBe(['base' => -0.01])
            ->and($figma['source'])->toBe($edited['source'])
            ->and(FoundationsMerge::edits($figma))->toBe([]);
    });

    it('turns a colour group the file fills back on, whether or not one of its stops was edited too', function () {
        $off = BrandEdits::set(fl_fm_loaded(), 'colorGroups', 'primary', ['enabled' => false]);
        $edited = BrandEdits::set($off, 'colors', 'primary-500', ['hex' => '#445566']);

        foreach ([$off, $edited] as $model) {
            expect(BrandModel::entry(FoundationsMerge::figmaValues($model), 'colorGroups', 'primary')['enabled'])->toBeTrue()
                ->and(FoundationsMerge::edits(FoundationsMerge::figmaValues($model)))->toBe([]);
        }
    });

    it('leaves the Brand\'s own tokens, which the file does not name, as they are', function () {
        $edited = BrandEdits::group(fl_fm_loaded(), 'accent', 'Accent', '#aa3300');
        $edited = BrandEdits::set($edited, 'colors', 'primary-500', ['hex' => '#445566']);

        expect(BrandEdits::hex(FoundationsMerge::figmaValues($edited), 'accent-500'))->toBe(BrandEdits::hex($edited, 'accent-500'));
    });
});

describe('unfilled()', function () {
    it('lists the library names the file does not fill, in BrandNames order, leaving out secondary', function () {
        $unfilled = FoundationsMerge::unfilled(BrandModel::defaults(), fl_fs_file());

        expect($unfilled)->toContain('color:primary-50', 'color:neutral-500', 'textStyle:display', 'textStyle:caption', 'spacing:xs', 'radius:full')
            ->not->toContain('color:primary-500', 'textStyle:h1', 'textStyle:body-md', 'spacing:lg', 'radius:md', 'color:secondary-500')
            ->and(array_slice($unfilled, 0, 2))->toBe(['color:primary-50', 'color:primary-100'])
            ->and(array_slice($unfilled, -3))->toBe(['radius:sm', 'radius:lg', 'radius:full']);
    });

    it('lists the stops of secondary the file does not fill once it fills one of them', function () {
        $file = fl_fm_file_with_colors([fl_fs_color('secondary-500', '#00aa55', 'secondary/500')]);

        $unfilled = FoundationsMerge::unfilled(BrandModel::defaults(), $file);

        expect(array_values(preg_grep('/^color:secondary-/', $unfilled)))->toBe(['color:secondary-50', 'color:secondary-100', 'color:secondary-200', 'color:secondary-300', 'color:secondary-400', 'color:secondary-600', 'color:secondary-700', 'color:secondary-800', 'color:secondary-900']);
    });
});

describe('keywords', function () {
    it('skips white, black and the radius none at their keyword\'s value', function () {
        $file = fl_fs_section(['colors' => [fl_fs_color('white', '#FFFFFF'), fl_fs_color('black', '#000000')], 'radii' => [fl_fs_number('none', 0)]]);

        $read = FoundationsMerge::figmaTokens(BrandModel::defaults(), $file);

        expect($read['errors'])->toBe([])
            ->and($read['tokens']['color'])->toBe([])
            ->and($read['tokens']['radius'])->toBe([])
            ->and(FoundationsMerge::rows(BrandModel::defaults(), $file))->toBe([]);
    });

    it('refuses white, black or none at another value: rename it in Figma', function () {
        $file = fl_fs_section(['colors' => [fl_fs_color('white', '#fafafa'), fl_fs_color('black', '#111111')], 'radii' => [fl_fs_number('none', 4)]]);

        $applied = FoundationsMerge::apply(BrandModel::defaults(), $file, []);

        expect($applied['errors'])->toBe([
            'The colour “white” is #fafafa, but “white” is the colour white itself (#ffffff): rename it in Figma.',
            'The colour “black” is #111111, but “black” is the colour black itself (#000000): rename it in Figma.',
            'The radius “none” is 4 px, but “none” is the radius none itself (0): rename it in Figma.',
        ])->and($applied['model'])->toBe(BrandModel::defaults());
    });
});

describe('colours', function () {
    it('fills a stop of a Brand colour group and turns the group on', function () {
        $file = fl_fs_section(['colors' => [fl_fs_color('secondary-500', '#00aa55', 'secondary/500')]]);

        $loaded = FoundationsMerge::firstLoad(BrandModel::defaults(), $file);

        expect(BrandModel::entry($loaded, 'colors', 'secondary-500'))->toBe(['slug' => 'secondary-500', 'group' => 'secondary', 'hex' => '#00aa55', 'name' => ''])
            ->and(BrandModel::entry($loaded, 'colorGroups', 'secondary')['enabled'])->toBeTrue();
    });

    it('turns a group on when the file fills one of its stops with the value the Brand already has', function () {
        $hex = BrandEdits::hex(BrandModel::defaults(), 'secondary-500');
        $file = fl_fs_section(['colors' => [fl_fs_color('secondary-500', $hex, 'secondary/500')]]);

        $loaded = FoundationsMerge::firstLoad(BrandModel::defaults(), $file);

        expect(BrandModel::entry($loaded, 'colorGroups', 'secondary')['enabled'])->toBeTrue();
    });

    it('leaves off a group the person turned off after a load, though the file fills its stops at the Brand\'s value again', function () {
        $file = fl_fs_section(['colors' => [fl_fs_color('secondary-500', '#00aa55', 'secondary/500')]]);
        $loaded = FoundationsMerge::firstLoad(BrandModel::defaults(), $file);
        $off = BrandEdits::set($loaded, 'colorGroups', 'secondary', ['enabled' => false]);

        $again = FoundationsMerge::apply($off, $file, []);

        expect(fl_fm_row($again['rows'], 'color:secondary-500')['status'])->toBe(FoundationsMerge::SAME)
            ->and(BrandModel::entry($again['model'], 'colorGroups', 'secondary')['enabled'])->toBeFalse();
    });

    it('names any other colour with Figma\'s name, its path spaced, in no group', function () {
        $file = fl_fs_section(['colors' => [fl_fs_color('navy-bg', '#000080', 'navy/bg'), fl_fs_color('navy-500', '#0000aa', 'navy/500')]]);

        $loaded = FoundationsMerge::firstLoad(BrandModel::defaults(), $file);

        expect(BrandModel::entry($loaded, 'colors', 'navy-bg'))->toBe(['slug' => 'navy-bg', 'group' => null, 'hex' => '#000080', 'name' => 'navy / bg'])
            ->and(BrandModel::entry($loaded, 'colors', 'navy-500'))->toBe(['slug' => 'navy-500', 'group' => null, 'hex' => '#0000aa', 'name' => 'navy / 500'])
            ->and(array_column($loaded['colorGroups'], 'slug'))->toBe(['primary', 'secondary', 'neutral']);
    });
});

describe('fonts', function () {
    it('makes the family of the file\'s body-md the principal font, and every other family a font of its own', function () {
        $file = fl_fs_section(['textStyles' => [
            fl_fs_style('h1', 'Heading 1', 'Manrope', null),
            fl_fs_style('h2', 'Heading 2', 'Manrope', null),
            fl_fs_style('body-md', 'Body', 'Inter', null),
        ]]);

        expect(FoundationsMerge::figmaTokens(BrandModel::defaults(), $file)['tokens']['font'])->toBe(['principal' => 'Inter', 'manrope' => 'Manrope']);
    });

    it('makes the family most of the file\'s styles use the principal font when it has no body-md', function () {
        $file = fl_fs_section(['textStyles' => [
            fl_fs_style('caption', 'Caption', 'Inter', null),
            fl_fs_style('h1', 'Heading 1', 'Playfair Display', null),
            fl_fs_style('h2', 'Heading 2', 'Playfair Display', null),
        ]]);

        expect(FoundationsMerge::figmaTokens(BrandModel::defaults(), $file)['tokens']['font'])->toBe(['principal' => 'Playfair Display', 'inter' => 'Inter']);
    });

    it('makes the first of the most used families the principal font on a tie', function () {
        $file = fl_fs_section(['textStyles' => [fl_fs_style('h1', 'Heading 1', 'Manrope', null), fl_fs_style('caption', 'Caption', 'Inter', null)]]);

        expect(FoundationsMerge::figmaTokens(BrandModel::defaults(), $file)['tokens']['font'])->toBe(['principal' => 'Manrope', 'inter' => 'Inter']);
    });

    it('loads every other family from Google under its name\'s slug, and the styles name it by that slug', function () {
        $file = fl_fs_section(['textStyles' => [fl_fs_style('h1', 'Heading 1', 'Playfair Display', null), fl_fs_style('body-md', 'Body', 'Inter', null)]]);

        $loaded = FoundationsMerge::firstLoad(BrandModel::defaults(), $file);

        expect($loaded['fonts'])->toBe([
            ['slug' => 'principal', 'family' => 'Inter', 'source' => 'google', 'url' => '', 'assetUid' => null, 'fallback' => null],
            ['slug' => 'playfair-display', 'family' => 'Playfair Display', 'source' => 'google', 'url' => '', 'assetUid' => null, 'fallback' => null],
        ])->and(BrandModel::entry($loaded, 'textStyles', 'h1')['font'])->toBe('playfair-display')
            ->and(BrandModel::entry($loaded, 'textStyles', 'body-md')['font'])->toBe('principal');
    });

    it('counts the families of the file\'s marks too', function () {
        $file = fl_fs_section([
            'textStyles' => [fl_fs_style('h1', 'Heading 1', 'Inter', null)],
            'marks' => [
                ['slug' => 'a', 'name' => 'A', 'text' => ['family' => 'Manrope', 'weight' => 700, 'italic' => false, 'letterSpacing' => 0, 'size' => null]],
                ['slug' => 'b', 'name' => 'B', 'text' => ['family' => 'Manrope', 'weight' => 400, 'italic' => true, 'letterSpacing' => 0, 'size' => null]],
            ],
        ]);

        expect(FoundationsMerge::figmaTokens(BrandModel::defaults(), $file)['tokens']['font'])->toBe(['principal' => 'Manrope', 'inter' => 'Inter']);
    });
});

describe('what a file cannot give the Brand', function () {
    it('refuses a colour named as one of the colours the controls offer, giving it no token or row', function (string $slug) {
        $file = fl_fs_section(['colors' => [fl_fs_color($slug, '#123456'), fl_fs_color('navy-bg', '#000080', 'navy/bg')]]);

        $read = FoundationsMerge::figmaTokens(BrandModel::defaults(), $file);

        expect($read['errors'])->toBe(["The colour “{$slug}” is named as one of the colours the controls offer beside the Brand's (“{$slug}”): rename it in Figma."])
            ->and(array_keys($read['tokens']['color']))->toBe(['navy-bg'])
            ->and(fl_fm_row(FoundationsMerge::rows(BrandModel::defaults(), $file), "color:{$slug}"))->toBeNull()
            ->and(FoundationsMerge::apply(BrandModel::defaults(), $file, [])['model'])->toBe(BrandModel::defaults());
    })->with(['transparent', 'ink-soft', 'amber-400']);

    it('refuses a text style named as one of the sizes the controls offer beside the Brand\'s styles', function (string $slug) {
        $file = fl_fs_section(['textStyles' => [fl_fs_style($slug, 'Small', 'Inter', null), fl_fs_style('body-md', 'Body', 'Inter', null)]]);

        $read = FoundationsMerge::figmaTokens(BrandModel::defaults(), $file);

        expect($read['errors'])->toBe(["The text style “Small” is named as one of the sizes the controls offer beside the Brand's styles (“{$slug}”): rename it in Figma."])
            ->and(array_keys($read['tokens']['textStyle']))->toBe(['body-md']);
    })->with(['text-sm', 'text-base']);

    it('refuses a spacing variable named as one of the controls\' own spacing values (BRAND-TOKENS.md phase 6)', function (string $slug) {
        $file = fl_fs_section(['spacing' => [fl_fs_number($slug, 24), fl_fs_number('space-12', 12)]]);

        $read = FoundationsMerge::figmaTokens(BrandModel::defaults(), $file);

        expect($read['errors'])->toBe(["The spacing “{$slug}” is named as one of the values the controls offer beside the Brand's spacing (“{$slug}”): rename it in Figma."])
            ->and(array_keys($read['tokens']['spacing']))->toBe(['space-12']);
    })->with(['24', 'px', 'auto']);

    it('refuses a spacing variable named base, the Brand\'s base unit, which no padding or gap draws', function () {
        $file = fl_fs_section(['spacing' => [fl_fs_number('base', 6), fl_fs_number('space-12', 12)]]);

        $read = FoundationsMerge::figmaTokens(BrandModel::defaults(), $file);

        expect($read['errors'])->toBe(["The spacing “base” is named as the Brand's base unit (“base”), which no padding or gap draws: rename it in Figma."])
            ->and(array_keys($read['tokens']['spacing']))->toBe(['space-12']);
    });

    it('leaves out a colour with transparency with a note, not an error, and loads the rest', function () {
        $file = fl_fs_section(['colors' => [fl_fs_color('scrim', '#00000080', 'scrim'), fl_fs_color('navy-bg', '#000080', 'navy/bg')]]);

        $read = FoundationsMerge::figmaTokens(BrandModel::defaults(), $file);
        $applied = FoundationsMerge::apply(BrandModel::defaults(), $file, []);

        expect($read['errors'])->toBe([])
            ->and($read['notes'])->toBe(['The colour “scrim” (#00000080) has transparency: the Brand\'s colours are opaque, so it is not loaded. Give the variable an opaque colour, and set the opacity where it is used.'])
            ->and(array_keys($read['tokens']['color']))->toBe(['navy-bg'])
            ->and($applied['errors'])->toBe([])
            ->and(BrandModel::entry($applied['model'], 'colors', 'scrim'))->toBeNull()
            ->and(BrandModel::entry($applied['model'], 'colors', 'navy-bg')['hex'])->toBe('#000080');
    });

    it('gives no notes for a file whose colours are all opaque', function () {
        expect(FoundationsMerge::figmaTokens(BrandModel::defaults(), fl_fs_file())['notes'])->toBe([]);
    });
});

describe('a token of the Brand\'s own the file names too', function () {
    it('is both when the file gives it another value: no default, the person chooses, and a first load keeps the Brand\'s', function () {
        $brand = BrandModel::defaults();
        $brand['colors'][] = ['slug' => 'accent', 'group' => null, 'hex' => '#111111', 'name' => 'Accent'];
        $file = fl_fs_section(['colors' => [fl_fs_color('accent', '#222222')]]);

        $row = fl_fm_row(FoundationsMerge::rows($brand, $file), 'color:accent');

        expect($row['status'])->toBe(FoundationsMerge::BOTH)
            ->and($row['default'])->toBeNull()
            ->and($row['bound'])->toBeFalse()
            ->and(BrandModel::entry(FoundationsMerge::firstLoad($brand, $file), 'colors', 'accent')['hex'])->toBe('#111111')
            ->and(FoundationsMerge::apply($brand, $file, [])['errors'])->toBe(['color:accent changed both in Figma and in the Brand: choose take or keep.'])
            ->and(BrandModel::entry(FoundationsMerge::apply($brand, $file, ['color:accent' => FoundationsMerge::TAKE])['model'], 'colors', 'accent')['hex'])->toBe('#222222');
    });

    it('is both for a spacing of the Brand\'s own too, while a library name the Brand never loaded is the file\'s', function () {
        $brand = BrandModel::defaults();
        $brand['spacing'][] = ['slug' => 'gutter', 'value' => '20px', 'name' => ''];
        $file = fl_fs_section(['spacing' => [fl_fs_number('gutter', 24), fl_fs_number('lg', 24)]]);
        $rows = FoundationsMerge::rows($brand, $file);

        expect(fl_fm_row($rows, 'spacing:gutter')['status'])->toBe(FoundationsMerge::BOTH)
            ->and(fl_fm_row($rows, 'spacing:lg')['status'])->toBe(FoundationsMerge::CHANGED_FIGMA)
            ->and(fl_fm_row($rows, 'spacing:lg')['default'])->toBe(FoundationsMerge::TAKE);
    });

    it('marks a row bound once the token came from the file the Brand was loaded from', function () {
        $first = FoundationsMerge::rows(BrandModel::defaults(), fl_fs_file());
        $second = FoundationsMerge::rows(fl_fm_loaded(), fl_fs_file());

        expect(fl_fm_row($first, 'color:navy-bg')['bound'])->toBeFalse()
            ->and(fl_fm_row($second, 'color:navy-bg')['bound'])->toBeTrue();
    });
});

describe('choicesFor()', function () {
    it('offers keep for every row, take where the file has the token, and remove only where the file removed one that is no library name', function () {
        $without = array_replace(fl_fs_file(), ['colors' => [fl_fs_color('primary-500', '#112233', 'primary/500')], 'radii' => []]);
        unset($without['contentWidth']);
        $rows = FoundationsMerge::rows(fl_fm_loaded(), $without);
        $choices = static fn (string $key): array => FoundationsMerge::choicesFor(fl_fm_row($rows, $key));

        expect($choices('color:navy-bg'))->toBe([FoundationsMerge::KEEP, FoundationsMerge::REMOVE])
            ->and($choices('radius:md'))->toBe([FoundationsMerge::KEEP])
            ->and($choices('layout:sectionMax'))->toBe([FoundationsMerge::KEEP])
            ->and($choices('color:primary-500'))->toBe([FoundationsMerge::KEEP, FoundationsMerge::TAKE])
            ->and(FoundationsMerge::choicesFor(fl_fm_row(FoundationsMerge::rows(BrandModel::defaults(), fl_fs_file()), 'color:navy-bg')))->toBe([FoundationsMerge::KEEP, FoundationsMerge::TAKE]);
    });

    it('lets no load remove the layout, which every Brand keeps', function () {
        $without = fl_fs_file();
        unset($without['contentWidth']);
        $refused = FoundationsMerge::apply(fl_fm_loaded(), $without, ['layout:sectionMax' => FoundationsMerge::REMOVE]);

        expect(fl_fm_row($refused['rows'], 'layout:sectionMax')['status'])->toBe(FoundationsMerge::REMOVED)
            ->and($refused['errors'])->toBe(['layout:sectionMax is one of the library\'s names, which every Brand keeps.'])
            ->and($refused['model'])->toBe(fl_fm_loaded());
    });
});

describe('the sizes of a text style', function () {
    it('gives no sizes row for a style the file gives no Font Size variable', function () {
        $file = fl_fs_section(['textStyles' => [fl_fs_style('body-md', 'Body', 'Inter', null)]]);

        expect(fl_fm_row(FoundationsMerge::rows(BrandModel::defaults(), $file), 'textStyle:body-md.sizes'))->toBeNull();
    });

    it('compares a style\'s sizes with the Brand\'s when the file declared none last time, so a file that declares them now is changed in Figma', function () {
        $loaded = FoundationsMerge::firstLoad(BrandModel::defaults(), fl_fs_section(['textStyles' => [fl_fs_style('body-md', 'Body', 'Inter', null)]]));
        $sized = fl_fs_section(['sizes' => [fl_fs_size('font-size-body', ['base' => 18, 'lg' => 18])], 'textStyles' => [fl_fs_style('body-md', 'Body', 'Inter', 'font-size-body')]]);

        $row = fl_fm_row(FoundationsMerge::rows($loaded, $sized), 'textStyle:body-md.sizes');

        expect($row['status'])->toBe(FoundationsMerge::CHANGED_FIGMA)
            ->and($row['base'])->toBe(['base' => 16])
            ->and(BrandModel::entry(FoundationsMerge::firstLoad($loaded, $sized), 'textStyles', 'body-md')['sizes'])->toBe(['base' => 18, 'lg' => 18]);
    });
});

describe('the fonts the file\'s styles and marks draw', function () {
    it('keeps each style on its family when the principal font changes under it, so a second load is all the same', function () {
        $file = fl_fs_section(['textStyles' => [fl_fs_style('h1', 'Heading 1', 'Inter', null), fl_fs_style('body-md', 'Body', 'Manrope', null)]]);

        $loaded = FoundationsMerge::firstLoad(BrandModel::defaults(), $file);
        $font = static fn (string $style): ?string => BrandModel::styleFont($loaded, BrandModel::entry($loaded, 'textStyles', $style))['family'] ?? null;

        expect(BrandModel::entry($loaded, 'fonts', 'principal')['family'])->toBe('Manrope')
            ->and(BrandModel::entry($loaded, 'textStyles', 'h1')['font'])->toBe('inter')
            ->and($font('h1'))->toBe('Inter')
            ->and($font('body-md'))->toBe('Manrope')
            ->and(fl_fm_differ(FoundationsMerge::rows($loaded, $file)))->toBe([]);
    });

    it('keeps a style on the Brand\'s family when its font row is kept, and moves it to the file\'s when taken', function () {
        $first = fl_fs_section(['textStyles' => [fl_fs_style('h1', 'Heading 1', 'Inter', null), fl_fs_style('body-md', 'Body', 'Manrope', null)]]);
        $second = fl_fs_section(['textStyles' => [fl_fs_style('h1', 'Heading 1', 'Playfair Display', null), fl_fs_style('body-md', 'Body', 'Manrope', null)]]);
        $loaded = FoundationsMerge::firstLoad(BrandModel::defaults(), $first);
        $family = static fn (array $model): ?string => BrandModel::styleFont($model, BrandModel::entry($model, 'textStyles', 'h1'))['family'] ?? null;

        expect(fl_fm_row(FoundationsMerge::rows($loaded, $second), 'textStyle:h1.font')['status'])->toBe(FoundationsMerge::CHANGED_FIGMA)
            ->and($family(FoundationsMerge::apply($loaded, $second, ['textStyle:h1.font' => FoundationsMerge::KEEP])['model']))->toBe('Inter')
            ->and($family(FoundationsMerge::apply($loaded, $second, [])['model']))->toBe('Playfair Display');
    });
});
