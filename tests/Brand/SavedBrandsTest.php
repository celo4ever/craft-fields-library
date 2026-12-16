<?php

use celo4ever\fieldslibrary\brand\BrandFile;
use celo4ever\fieldslibrary\brand\SavedBrands;
use celo4ever\fieldslibrary\tests\Brand\Support\BrandHarness;

require_once __DIR__ . '/Support/brand-files.php';

// The Brands a site keeps aside (docs/specs/P4-BRAND.md §9): the tokens of each one loaded from a Figma file tell a preset
// waiting for its Brand (the style presets made from a design system's sets, its imports) from a preset that is wrong.

describe('the saved Brands', function () {
    it('are read from the directory\'s JSON files, by name, leaving out what does not decode', function () {
        $dir = sys_get_temp_dir() . '/fl-saved-brands-' . bin2hex(random_bytes(4));
        mkdir($dir);
        file_put_contents("{$dir}/ilumnia.json", json_encode(fl_sb_file('ILU', 'Ilumnia', 'ilumnia')));
        file_put_contents("{$dir}/area.json", json_encode(fl_sb_file('AREA', 'Area', 'area')));
        file_put_contents("{$dir}/notes.json", 'not json');
        file_put_contents("{$dir}/readme.txt", 'x');

        expect(array_keys(SavedBrands::read($dir)))->toBe(['area.json', 'ilumnia.json'])
            ->and(SavedBrands::read("{$dir}/missing"))->toBe([]);
        array_map('unlink', glob("{$dir}/*"));
        rmdir($dir);
    });

    it('give the tokens of every saved Brand but the active one, each with the file it is in', function () {
        $files = ['area.json' => fl_sb_file('AREA', 'Area', 'area'), 'ilumnia.json' => fl_sb_file('ILU', 'Ilumnia', 'ilumnia'), 'other.json' => ['schema' => 'x']];
        $whileArea = SavedBrands::inactiveTokens($files, 'AREA');

        expect($whileArea['ilumnia-ink'] ?? null)->toBe(['file' => 'ilumnia.json', 'fileName' => 'Ilumnia', 'fileKey' => 'ILU'])
            ->and(array_key_exists('area-ink', $whileArea))->toBeFalse()
            ->and(array_unique(array_column($whileArea, 'file')))->toBe(['ilumnia.json'])
            ->and(array_key_exists('area-ink', SavedBrands::inactiveTokens($files, null)))->toBeTrue()
            // A Brand loaded from no Figma file adds none.
            ->and(SavedBrands::inactiveTokens(['site.json' => BrandFile::of(BrandHarness::siteModel(), '2026-10-23T10:00:00Z', 'Craft Base')], null))->toBe([]);
    });

    it('say a preset waits for its Brand only when every node failed on a saved Brand\'s token', function () {
        $inactive = SavedBrands::inactiveTokens(['ilumnia.json' => fl_sb_file('ILU', 'Ilumnia', 'ilumnia')], 'AREA');
        $errors = ['button' => 'style.bgColor: Unknown value…', 'label' => 'style.textColor: Unknown value…'];

        expect(SavedBrands::reason($errors, ['button' => 'ilumnia-ink', 'label' => 'ilumnia-ink'], $inactive))->toBe("its values are tokens of the Brand saved in ilumnia.json (“Ilumnia”, ILU), whose Figma file is not the active Brand's.")
            ->and(SavedBrands::reason($errors, ['button' => 'ilumnia-ink', 'label' => 'blue'], $inactive))->toBeNull()
            ->and(SavedBrands::reason($errors, ['button' => 'ilumnia-ink'], $inactive))->toBeNull()
            ->and(SavedBrands::reason([], [], $inactive))->toBeNull();
    });

    it('make one rule: the import\'s lock first, then the saved Brands\' tokens, the failures keyed by node or by settings path', function () {
        $import = 'promo is imported from “Other” (OTHER).';
        $saved = "its values are tokens of the Brand saved in ilumnia.json (“Ilumnia”, ILU), whose Figma file is not the active Brand's.";
        $waiting = SavedBrands::waiting(static fn (string $component): ?string => $component === 'promo' ? $import : null, SavedBrands::inactiveTokens(['ilumnia.json' => fl_sb_file('ILU', 'Ilumnia', 'ilumnia')], 'AREA'));

        expect($waiting('promo', [], []))->toBe($import)
            ->and($waiting('promo', ['button' => 'x'], ['button' => 'blue']))->toBe($import)
            ->and($waiting('badge', ['button' => 'x'], ['button' => 'ilumnia-ink']))->toBe($saved)
            ->and($waiting('badge', ['settings.nodes.root.style.textColor' => 'x'], ['settings.nodes.root.style.textColor' => 'ilumnia-ink']))->toBe($saved)
            ->and($waiting('badge', ['button' => 'x'], ['button' => 'blue']))->toBeNull()
            ->and($waiting('badge', [], []))->toBeNull();
    });
});
