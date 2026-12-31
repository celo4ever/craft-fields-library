<?php

use celo4ever\fieldslibrary\render\ViewableAssetSource;
use celo4ever\fieldslibrary\render\views\AssetView;
use celo4ever\fieldslibrary\tests\Render\Support\ArrayAssetSource;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;

require_once __DIR__ . '/support.php';

// A CP preview resolves only the assets its user may view (SECURITY-REVIEW-2026-11.md F5): the rule is the lookup's,
// so a stored preset's samples, a referenced preset's and a node background go through it as posted ones do.

const FL_VA_PRIVATE = 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee';
const FL_VA_PUBLIC = 'bbbbbbbb-bbbb-4ccc-8ddd-eeeeeeeeeeee';

describe('the CP preview\'s assets', function () {
    it('drops an asset its user may not view, as a uid that no longer resolves', function () {
        $inner = new ArrayAssetSource([FL_VA_PRIVATE => new AssetView('/private/contract.jpg', 'Contract', 1600, 900), FL_VA_PUBLIC => new AssetView('/uploads/visual.jpg', 'Visual', 1600, 900)]);
        $source = new ViewableAssetSource($inner, static fn (string $uid): bool => $uid !== FL_VA_PRIVATE);
        $found = $source->find([FL_VA_PRIVATE, FL_VA_PUBLIC]);

        expect($found[FL_VA_PRIVATE])->toBeNull()
            ->and($found[FL_VA_PUBLIC]?->url)->toBe('/uploads/visual.jpg');
    });

    it('previews a stored sample its user may not view as the placeholder\'s picture, its file nowhere in the markup', function () {
        $inner = new ArrayAssetSource([FL_VA_PRIVATE => new AssetView('/private/contract.jpg', 'Contract', 1600, 900)]);
        $h = RenderHarness::make(['assets' => new ViewableAssetSource($inner, static fn (string $uid): bool => false)]);
        $html = (string) $h->engine->renderPreset('hero', null, ['mode' => 'preview', 'variant' => 'default', 'settings' => ['samples' => ['visual' => FL_VA_PRIVATE]]]);

        expect($html)->not->toContain('/private/contract.jpg')
            ->and($html)->toContain(AssetView::picture(1)->url);
    });

    it('checks unseen uids in a single batch and caches the answers across calls', function () {
        $inner = new ArrayAssetSource([
            FL_VA_PRIVATE => new AssetView('/private/contract.jpg', 'Contract', 1600, 900),
            FL_VA_PUBLIC => new AssetView('/uploads/visual.jpg', 'Visual', 1600, 900),
        ]);
        $batches = [];
        $source = new ViewableAssetSource(
            $inner,
            static fn (): bool => throw new RuntimeException('single lookup should not be called'),
            static function (array $uids) use (&$batches): array {
                $batches[] = $uids;

                return [FL_VA_PRIVATE => false, FL_VA_PUBLIC => true];
            },
        );
        $first = $source->find([FL_VA_PRIVATE, FL_VA_PUBLIC]);
        $second = $source->find([FL_VA_PRIVATE, FL_VA_PUBLIC]);

        expect($batches)->toBe([[FL_VA_PRIVATE, FL_VA_PUBLIC]])
            ->and($first[FL_VA_PRIVATE])->toBeNull()
            ->and($first[FL_VA_PUBLIC]?->url)->toBe('/uploads/visual.jpg')
            ->and($second[FL_VA_PRIVATE])->toBeNull()
            ->and($second[FL_VA_PUBLIC]?->url)->toBe('/uploads/visual.jpg');
    });

    it('is what Craft\'s asset source gives a CP request', function () {
        $source = (string) file_get_contents(dirname(__DIR__, 2) . '/src/render/CraftCollaborators.php');

        expect($source)->toContain('getIsCpRequest()')
            ->and($source)->toContain('new ViewableAssetSource(');
    });
});
