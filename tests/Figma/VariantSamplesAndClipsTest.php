<?php

use celo4ever\fieldslibrary\figma\build\PackageBuilder;
use celo4ever\fieldslibrary\figma\build\SampleImages;
use celo4ever\fieldslibrary\figma\model\Modeler;
use celo4ever\fieldslibrary\figma\translate\StylePresets;
use celo4ever\fieldslibrary\figma\translate\Translator;
use celo4ever\fieldslibrary\packages\SampleAssets;

require_once __DIR__ . '/support.php';

describe('per-variant sample images', function () {
    it('tracks variant-only imageRef overrides and wires preset sample UIDs separately', function () {
        $imageNode = static fn (string $ref): array => fl_fg_node(
            'RECTANGLE',
            'Hero Photo',
            [
                'fills' => [['type' => 'IMAGE', 'imageRef' => $ref, 'scaleMode' => 'FILL']],
                'layoutSizingHorizontal' => 'FIXED',
                'layoutSizingVertical' => 'FIXED',
            ],
            [],
            [0, 0, 400, 300],
        );

        $defaultStructure = fl_fg_structure(fl_fg_node('FRAME', 'Root', ['layoutMode' => 'VERTICAL'], [$imageNode('ref-default')], [0, 0, 1440, 400]));
        $defaultStructure['handle'] = 'demo-card';
        $variantStructure = fl_fg_structure(fl_fg_node('FRAME', 'Root', ['layoutMode' => 'VERTICAL'], [$imageNode('ref-services')], [0, 0, 1440, 400]));
        $variantStructure['handle'] = 'demo-card';
        $sameStructure = fl_fg_structure(fl_fg_node('FRAME', 'Root', ['layoutMode' => 'VERTICAL'], [$imageNode('ref-default')], [0, 0, 1440, 400]));
        $sameStructure['handle'] = 'demo-card';

        $translator = fl_fg_translator();
        $defaultStyles = $translator->translate($defaultStructure);
        $variantStyles = $translator->translate($variantStructure);
        $sameStyles = $translator->translate($sameStructure);

        $servicesPreset = StylePresets::preset($defaultStructure, $defaultStyles, ['handle' => 'services', 'name' => 'Services', 'properties' => ['Style' => 'Services']], $variantStructure, $variantStyles);
        $samePreset = StylePresets::preset($defaultStructure, $defaultStyles, ['handle' => 'alt', 'name' => 'Alt', 'properties' => ['Style' => 'Alt']], $sameStructure, $sameStyles);

        expect($servicesPreset['preset']['images'] ?? null)->toBe(['heroPhoto' => 'ref-services'])
            ->and($samePreset['preset'])->not->toHaveKey('images');

        $defaultStyles['presets'] = [
            'services' => $servicesPreset['preset'],
            'alt' => $samePreset['preset'],
        ];

        $png1 = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+ip1sAAAAASUVORK5CYII=');
        $png2 = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
        $snapshot = [
            'fills' => [
                'ref-default' => 'fills/default.png',
                'ref-services' => 'fills/services.png',
            ],
        ];
        $read = static fn (string $path): ?string => match ($path) {
            'fills/default.png' => $png1,
            'fills/services.png' => $png2,
            default => null,
        };

        $samples = SampleImages::of($defaultStructure, $snapshot, $read, $defaultStyles);
        expect(array_keys($samples))->toBe(['heroPhoto', 'heroPhoto--services'])
            ->and($samples['heroPhoto']['bytes'])->toBe($png1)
            ->and($samples['heroPhoto--services']['bytes'])->toBe($png2);

        $content = (new Modeler())->model($defaultStructure);
        $files = PackageBuilder::build($defaultStructure, $defaultStyles, $content, 'snap-hash', $samples, []);

        expect($files)->toHaveKey('samples/heroPhoto.png')
            ->and($files)->toHaveKey('samples/heroPhoto--services.png');

        $defaultJson = json_decode($files['presets/default.json'], true, 512, JSON_THROW_ON_ERROR);
        $servicesJson = json_decode($files['presets/services.json'], true, 512, JSON_THROW_ON_ERROR);
        $altJson = json_decode($files['presets/alt.json'], true, 512, JSON_THROW_ON_ERROR);

        expect($defaultJson['settings']['samples'])->toBe(['heroPhoto' => SampleAssets::uid('demo-card', 'heroPhoto')])
            ->and($servicesJson['settings']['samples'])->toBe(['heroPhoto' => SampleAssets::uid('demo-card', 'heroPhoto--services')])
            ->and($altJson['settings']['samples'])->toBe(['heroPhoto' => SampleAssets::uid('demo-card', 'heroPhoto')]);
    });
});

describe('overflow clip and clipped row warning', function () {
    it('emits overflow clip and warns when a non-scrolling non-wrapping flex row overflows', function () {
        $child = static fn (string $name, float $x, float $w): array => fl_fg_node(
            'FRAME',
            $name,
            ['layoutMode' => 'VERTICAL', 'layoutSizingHorizontal' => 'FIXED', 'layoutSizingVertical' => 'FIXED'],
            [],
            [$x, 0, $w, 48],
        );
        $structure = fl_fg_structure(fl_fg_node(
            'FRAME',
            'More cases',
            ['layoutMode' => 'HORIZONTAL', 'itemSpacing' => 20, 'clipsContent' => true],
            [
                $child('Card 1', 0, 260),
                $child('Card 2', 280, 260),
            ],
            [0, 0, 390, 48],
        ));

        $translated = fl_fg_translator()->translate($structure);
        $warnings = array_values(array_filter($translated['issues'], static fn (array $i): bool => $i['code'] === 'translate.overflow.clipped_row'));

        expect($translated['nodes']['section']['style']['overflow'] ?? null)->toBe('clip')
            ->and($warnings)->toHaveCount(1)
            ->and($warnings[0]['severity'])->toBe('warning')
            ->and($warnings[0]['node'])->toBe('section');
    });

    it('does not warn when a clipped flex row fits within its inner width', function () {
        $child = static fn (string $name, float $x, float $w): array => fl_fg_node(
            'FRAME',
            $name,
            ['layoutMode' => 'VERTICAL', 'layoutSizingHorizontal' => 'FIXED', 'layoutSizingVertical' => 'FIXED'],
            [],
            [$x, 0, $w, 48],
        );
        $badge = fl_fg_node('RECTANGLE', 'Badge', ['layoutPositioning' => 'ABSOLUTE'], [], [380, 0, 40, 40]);
        $structure = fl_fg_structure(fl_fg_node(
            'FRAME',
            'Row',
            ['layoutMode' => 'HORIZONTAL', 'itemSpacing' => 10, 'clipsContent' => true],
            [
                $child('A', 0, 100),
                $child('B', 110, 100),
                $badge,
            ],
            [0, 0, 390, 48],
        ));

        $translated = fl_fg_translator()->translate($structure);
        $warnings = array_values(array_filter($translated['issues'], static fn (array $i): bool => $i['code'] === 'translate.overflow.clipped_row'));

        expect($translated['nodes']['section']['style']['overflow'] ?? null)->toBe('clip')
            ->and($warnings)->toBe([]);
    });
});
