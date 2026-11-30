<?php

// Builders of FigmaFoundations sections (brand\FigmaFoundations' shape, as fromConfig() reads it back) for the tests of
// the merge into the Brand and of the text tokens: a file of two modes, Mobile (base) and Desktop (lg), unless a test
// gives its own.

// Pre:  $parts replaces any part of the section (colors, sizes, spacing, radii, contentWidth, textStyles, marks, modes…)
// Post: returns a section of the file 'Test file' (key k1) with no tokens but those of $parts
function fl_fs_section(array $parts = []): array
{
    return array_replace([
        'source' => ['fileKey' => 'k1', 'fileName' => 'Test file', 'exportedAt' => '2026-11-01'],
        'typeCollection' => 'C:type',
        'defaultMode' => 'd',
        'modes' => ['m' => ['name' => 'Mobile', 'breakpoint' => 'base'], 'd' => ['name' => 'Desktop', 'breakpoint' => 'lg']],
        'colors' => [],
        'sizes' => [],
        'spacing' => [],
        'textStyles' => [],
    ], $parts);
}

// Pre:  $slug is the slug Figma's name $name writes
// Post: returns a colour variable of the section
function fl_fs_color(string $slug, string $hex, ?string $name = null): array
{
    return ['slug' => $slug, 'name' => $name ?? $slug, 'id' => "V:{$slug}", 'hex' => $hex];
}

// Pre:  $values maps a breakpoint to px
// Post: returns a Font Size variable of the section
function fl_fs_size(string $slug, array $values): array
{
    return ['slug' => $slug, 'name' => str_replace('-', '/', $slug), 'id' => "V:{$slug}", 'values' => $values];
}

// Pre:  $size names a Font Size variable of the section, or is null; $more adds or replaces fields (lineHeights,
//       letterSpacings, lineHeightUnit, case, italic…)
// Post: returns a text style of the section
function fl_fs_style(string $slug, string $name, string $family, ?string $size, array $more = []): array
{
    return array_replace(['slug' => $slug, 'name' => $name, 'family' => $family, 'weight' => 400, 'italic' => false, 'lineHeight' => 1.5, 'letterSpacing' => 0, 'size' => $size], $more);
}

// Pre:  $slug is a spacing or radius slug
// Post: returns a number variable of the section
function fl_fs_number(string $slug, int|float $px): array
{
    return ['slug' => $slug, 'name' => $slug, 'id' => "V:{$slug}", 'px' => $px];
}

// Pre:  none
// Post: returns the section of a small but complete file: primary-500, a named colour navy / bg, the Font Size
//       variables of h1 (36 → 56) and body (16), the styles h1 (Manrope 700, percent line height) and body-md (Inter),
//       spacing lg 24, radius md 8, a content width of 1200 and a mark Accent in primary-500 and Manrope
function fl_fs_file(): array
{
    return fl_fs_section([
        'colors' => [fl_fs_color('primary-500', '#112233', 'primary/500'), fl_fs_color('navy-bg', '#000080', 'navy/bg')],
        'sizes' => [fl_fs_size('font-size-h1', ['base' => 36, 'lg' => 56]), fl_fs_size('font-size-body', ['base' => 16, 'lg' => 16])],
        'spacing' => [fl_fs_number('lg', 24)],
        'radii' => [fl_fs_number('md', 8)],
        'contentWidth' => ['name' => 'content-width', 'id' => 'V:cw', 'px' => 1200],
        'textStyles' => [
            fl_fs_style('h1', 'Heading 1', 'Manrope', 'font-size-h1', ['weight' => 700, 'lineHeight' => 1.1, 'letterSpacing' => -0.01, 'lineHeightUnit' => 'percent']),
            fl_fs_style('body-md', 'Body', 'Inter', 'font-size-body'),
        ],
        'marks' => [['slug' => 'accent', 'name' => 'Accent', 'fill' => ['color' => 'primary-500'], 'text' => ['family' => 'Manrope', 'weight' => 700, 'italic' => false, 'letterSpacing' => 0, 'size' => null]]],
    ]);
}

// Pre:  $hex is the export's colour «brand/Ink»
// Post: returns a small figma-foundations@1 export that reads: one colour, a Font Size collection with Desktop and
//       Mobile modes and one text style, from the file «Kit» (K)
function fl_fs_export(string $hex = '#051B1D'): array
{
    return [
        'schema' => 'figma-foundations@1',
        'source' => ['fileKey' => 'K', 'fileName' => 'Kit', 'exportedAt' => '2026-11-20T10:00:00Z'],
        'collections' => [
            ['id' => 'C:color', 'name' => 'Colors', 'defaultModeId' => 'c0', 'modes' => [['id' => 'c0', 'name' => 'Default']]],
            ['id' => 'C:type', 'name' => 'Font Size', 'defaultModeId' => 'd', 'modes' => [['id' => 'd', 'name' => 'Desktop'], ['id' => 'm', 'name' => 'Mobile']]],
        ],
        'variables' => [
            ['id' => 'V:ink', 'name' => 'brand/Ink', 'type' => 'COLOR', 'collection' => 'C:color', 'values' => ['c0' => $hex]],
            ['id' => 'V:h1', 'name' => 'heading/h1', 'type' => 'FLOAT', 'collection' => 'C:type', 'values' => ['d' => 56, 'm' => 36]],
        ],
        'textStyles' => [
            ['name' => 'Typography/Headings/Heading 1', 'family' => 'Manrope', 'style' => 'Bold', 'size' => 56, 'sizeVariable' => 'V:h1', 'lineHeight' => ['unit' => 'PERCENT', 'value' => 110], 'letterSpacing' => ['unit' => 'PERCENT', 'value' => 0]],
        ],
    ];
}
