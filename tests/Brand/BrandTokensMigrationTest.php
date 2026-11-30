<?php

use celo4ever\fieldslibrary\brand\BrandModel;
use celo4ever\fieldslibrary\brand\FigmaFoundations;
use celo4ever\fieldslibrary\migrations\m261118_001900_fl_brand_tokens as Migration;
use celo4ever\fieldslibrary\tests\Brand\Support\BrandEdits;

// The 2.16.0 Brand tokens (m261118_001900_fl_brand_tokens, docs/specs/BRAND-TOKENS.md §7): the stored Brand's Figma
// section is loaded as a first load with the default choices, and the migration prints what that load did, a line per
// row that is not the same, then the library names the file leaves to the Brand. The part that writes Project Config
// is the site's upgrade replay's to check.

// Pre:  $overrides replace entries of the stored section's maps (keyed by slug)
// Post: returns a Figma section as Project Config stores it, read back: primary-500, a named colour navy/bg and white
//       at #ffffff, the spacing md at 20 px, and body-md in Manrope
function fl_btm_section(array $overrides = []): array
{
    return FigmaFoundations::fromConfig(array_replace_recursive([
        'source' => ['fileKey' => 'k', 'fileName' => 'Test', 'exportedAt' => '2026-11-18'],
        'typeCollection' => 'C:type',
        'defaultMode' => 'm',
        'modes' => ['m' => ['name' => 'Mobile', 'breakpoint' => 'base']],
        'colors' => [
            'primary-500' => ['name' => 'primary/500', 'id' => 'V:p', 'hex' => '#123456', 'sortOrder' => 0],
            'navy-bg' => ['name' => 'navy/bg', 'id' => 'V:n', 'hex' => '#102030', 'sortOrder' => 1],
            'white' => ['name' => 'white', 'id' => 'V:w', 'hex' => '#ffffff', 'sortOrder' => 2],
        ],
        'sizes' => ['body' => ['name' => 'body', 'id' => 'V:b', 'values' => ['base' => 16]]],
        'spacing' => ['md' => ['name' => 'md', 'id' => 'V:s', 'px' => 20]],
        'textStyles' => ['body-md' => ['name' => 'Body/Md', 'family' => 'Manrope', 'weight' => 400, 'lineHeight' => 1.6, 'letterSpacing' => -0.02, 'size' => 'body']],
    ], $overrides));
}

describe('report()', function () {
    it('prints each row the first load changes: its key, status and choice, then the Brand\'s value and the one it takes', function () {
        $lines = Migration::report(BrandModel::defaults(), fl_btm_section());

        expect($lines)->toContain('color:primary-500 (figma, take): ' . BrandEdits::hex(BrandModel::defaults(), 'primary-500') . ' → #123456')
            ->toContain('color:navy-bg (new, take): — → #102030')
            ->toContain('spacing:md (figma, take): 16px → 20px')
            ->toContain('font:principal (figma, take): Inter → Manrope')
            ->toContain('textStyle:body-md.font (figma, take): Inter → Manrope');
    });

    it('leaves out the rows the file and the Brand agree on, and the keyword colours at their own value', function () {
        $lines = implode("\n", Migration::report(BrandModel::defaults(), fl_btm_section()));

        expect($lines)->not->toContain('textStyle:body-md.weight')
            ->not->toContain('textStyle:body-md.sizes')
            ->not->toContain('color:white');
    });

    it('ends with the library names the file does not fill, which the Brand keeps', function () {
        $lines = Migration::report(BrandModel::defaults(), fl_btm_section());

        expect($lines[array_key_last($lines)])->toStartWith('library names the file does not fill (the Brand keeps its own): color:primary-50, ')
            ->toContain('textStyle:h1')
            ->toContain('radius:full')
            ->not->toContain('color:primary-500,')
            ->not->toContain('spacing:md,')
            ->not->toContain('secondary-');
    });

    it('prints nothing but the unfilled names for a Brand already holding the file', function () {
        $section = fl_btm_section();
        $loaded = BrandModel::fromConfig(['figma' => FigmaFoundations::toConfig($section)] + BrandModel::toConfig(BrandModel::defaults()));

        expect(Migration::report($loaded, $section))->toHaveCount(1)
            ->and(Migration::report($loaded, $section)[0])->toStartWith('library names the file does not fill');
    });
});

describe('the migration', function () {
    it('is the plugin schema 2.16.0, which the plugin declares or a later one', function () {
        $plugin = (string) file_get_contents(dirname(__DIR__, 2) . '/src/BaseFields.php');
        preg_match('/public string \$schemaVersion = \'([0-9.]+)\';/', $plugin, $schema);

        expect(Migration::SCHEMA_VERSION)->toBe('2.16.0')
            ->and(version_compare($schema[1] ?? '0', '2.16.0', '>='))->toBeTrue();
    });

    it('refuses to be reverted, naming its rollback snapshot', function () {
        $migration = (new ReflectionClass(Migration::class))->newInstanceWithoutConstructor();
        ob_start();
        $reverted = $migration->safeDown();
        $said = (string) ob_get_clean();

        expect($reverted)->toBeFalse()
            ->and($said)->toContain('pre-brand-tokens');
    });
});
