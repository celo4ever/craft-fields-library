<?php

// The Section bands (resources/css/grounds.css, docs/specs/DIVIDERS.md): a background from edge to edge with the space
// above and below it, and the Background tone that keeps the texts inside readable on it, the Section's own titles in
// the ink tokens; each shape band ends in its divider (plugin schema 2.23.0), with room above it for a background video's
// pause control, which sits above the divider (BackgroundVideoRoomTest).

const FL_SB_BANDS = [
    'band-dark-wave' => ['neutral-900', 'dark'],
    'band-slant' => ['neutral-100', 'tinted'],
];

// Pre:  $handle is a shipped Section preset
// Post: returns its file, decoded
function fl_sb_preset(string $handle): array
{
    return json_decode((string) file_get_contents(dirname(__DIR__, 2) . "/src/components/section/presets/{$handle}.json"), true, 512, JSON_THROW_ON_ERROR);
}

it('paints the band on the section with its tone and the space above and below it, ready for the block\'s own background', function (string $handle, string $bg, string $ground) {
    $preset = fl_sb_preset($handle);

    expect($preset['settings']['nodes']['section']['style'])->toEqual([
        'paddingTop' => 'section', 'paddingBottom' => ['base' => 'section', 'backgroundVideo' => '25', 'md:backgroundVideo' => '31'], 'bgColor' => $bg, 'ground' => $ground,
        'bgSize' => 'cover', 'bgPosition' => 'center', 'bgRepeat' => 'no-repeat', 'position' => 'relative', 'isolation' => 'isolate',
    ])
        ->and($preset['isDefault'])->toBeFalse();
})->with(array_map(static fn (string $h, array $v): array => [$h, ...$v], array_keys(FL_SB_BANDS), FL_SB_BANDS));

it('writes the titles in the ink tokens, so the band\'s tone colours them', function (string $handle) {
    $nodes = fl_sb_preset($handle)['settings']['nodes'];

    expect(array_map(static fn (string $id): string => $nodes[$id]['style']['textColor'], ['heading.chip', 'heading.title', 'heading.subtitle', 'heading.description']))->toBe(['ink-accent', 'ink', 'ink-soft', 'ink-muted']);
})->with(array_keys(FL_SB_BANDS));

it('draws the Carousel\'s dots, which sit on the band below the slides, in an ink token', function (string $handle) {
    $preset = json_decode((string) file_get_contents(dirname(__DIR__, 2) . "/src/components/carousel/presets/{$handle}.json"), true, 512, JSON_THROW_ON_ERROR);

    expect($preset['settings']['nodes']['controls.dot']['style']['bgColor'])->toBe('ink-strong');
})->with(['standard', 'minimal']);
