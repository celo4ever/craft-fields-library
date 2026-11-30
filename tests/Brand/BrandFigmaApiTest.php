<?php

use celo4ever\fieldslibrary\brand\Brand;
use celo4ever\fieldslibrary\brand\BrandModel;
use celo4ever\fieldslibrary\brand\FoundationsExport;
use celo4ever\fieldslibrary\brand\FoundationsMerge;
use celo4ever\fieldslibrary\presets\ApiEnvelope;
use celo4ever\fieldslibrary\tests\Brand\Support\BrandHarness;

require_once __DIR__ . '/Support/foundations.php';

// The Brand page's «Figma» tab (docs/specs/BRAND-TOKENS.md §5, phase 5): GET api/brand/figma shows the Brand's source,
// the export on disk and the rows a load of it would write; POST applies the person's choices through the console's
// path (Brand::applyFoundations()), refused when the Brand or the export changed since the page read them.

// Pre:  $export is the export to put on disk, null for none, a string for a file's raw text
// Post: returns a harness whose Brand was loaded once from fl_fs_export(), as the 2.16.0 migration loads it (no
//       fingerprint, no load time), with $export on disk
function fl_bfa_harness(array|string|null $export): BrandHarness
{
    $h = new BrandHarness();
    $section = FoundationsExport::read(fl_fs_export())['section'];
    $h->config['fieldsLibrary']['brand'] = BrandModel::toConfig(FoundationsMerge::firstLoad(BrandModel::defaults(), $section));
    if ($export !== null) {
        file_put_contents($h->exportPath, is_string($export) ? $export : json_encode($export, JSON_THROW_ON_ERROR));
    }

    return $h;
}

// Pre:  $outcome is an Outcome
// Post: returns [status, the body as the client reads it]
function fl_bfa_sent(celo4ever\fieldslibrary\presets\Outcome $outcome): array
{
    $sent = ApiEnvelope::fromOutcome($outcome);

    return [$sent['status'], json_decode(ApiEnvelope::encode($sent['body']), true, 512, JSON_THROW_ON_ERROR)];
}

// Pre:  $h is a harness; $choices the row choices to post
// Post: returns the POST api/brand/figma body for the view the page holds now
function fl_bfa_body(BrandHarness $h, array $choices = []): array
{
    $view = $h->brand->figmaView();

    return ['choices' => $choices, 'expectedVersion' => $view['version'], 'exportStamp' => $view['export']['stamp']];
}

describe('GET api/brand/figma', function () {
    it('shows the Brand\'s source and, for the export it was loaded from, no row to choose: the load is the file as it stands', function () {
        $h = fl_bfa_harness(fl_fs_export());
        $view = $h->brand->figmaView();

        expect($view['source'])->toMatchArray(['fileKey' => 'K', 'fileName' => 'Kit', 'fingerprint' => null, 'loadedAt' => null])
            ->and($view['export'])->toMatchArray(['state' => FoundationsExport::READY, 'file' => ['fileKey' => 'K', 'fileName' => 'Kit', 'exportedAt' => '2026-11-20T10:00:00Z'], 'sameFile' => true, 'loaded' => true])
            ->and($view['rows'])->toBe([])
            ->and($view['errors'])->toBe([])
            ->and($view['version'])->toBe(Brand::version($h->brand->current()));
        $h->cleanup();
    });

    it('lists a changed token with its choices and default, and says the export is newer than the load', function () {
        $h = fl_bfa_harness(fl_fs_export('#112233'));
        $view = $h->brand->figmaView();
        $row = $view['rows'][0];

        expect($view['export']['loaded'])->toBeFalse()
            ->and($view['rows'])->toHaveCount(1)
            ->and($row)->toMatchArray(['key' => 'color:brand-ink', 'status' => FoundationsMerge::CHANGED_FIGMA, 'figma' => '#112233', 'brand' => '#051b1d', 'default' => FoundationsMerge::TAKE])
            ->and($row['choices'])->toBe([FoundationsMerge::KEEP, FoundationsMerge::TAKE]);
        $h->cleanup();
    });

    it('tells a missing, unreadable, refused and invalid export apart, with no rows', function () {
        $refused = fl_fs_export() + ['fingerprint' => 'deadbeef'];
        $invalid = ['schema' => 'figma-foundations@9', 'source' => ['fileKey' => 'K', 'fileName' => 'Kit', 'exportedAt' => 'x']];
        $states = [];
        foreach (['missing' => null, 'unreadable' => '{not json', 'refused' => $refused, 'invalid' => $invalid] as $name => $export) {
            $h = fl_bfa_harness($export);
            $view = $h->brand->figmaView();
            $states[$name] = [$view['export']['state'], $view['rows'], $view['export']['stamp']];
            $h->cleanup();
        }

        expect($states)->toBe([
            'missing' => [FoundationsExport::MISSING, [], null],
            'unreadable' => [FoundationsExport::UNREADABLE, [], null],
            'refused' => [FoundationsExport::REFUSED, [], null],
            'invalid' => [FoundationsExport::INVALID, [], null],
        ]);
    });
});

describe('POST api/brand/figma', function () {
    it('loads the choices once, records the export\'s fingerprint and load time, and answers the Brand and its new view', function () {
        $h = fl_bfa_harness(fl_fs_export('#112233'));
        [$status, $body] = fl_bfa_sent($h->brand->applyFigma(fl_bfa_body($h)));
        $stored = $h->brand->current();

        expect($status)->toBe(200)
            ->and($body['data']['status'])->toBe('saved')
            ->and($body['data']['figma']['rows'])->toBe([])
            ->and($body['data']['figma']['export']['loaded'])->toBeTrue()
            ->and($body['data']['version'])->toBe(Brand::version($stored))
            ->and(array_column($stored['colors'], 'hex', 'slug')['brand-ink'])->toBe('#112233')
            ->and($stored['source']['fingerprint'])->toBeString()
            ->and($stored['source']['loadedAt'])->toBeString()
            ->and($h->writes)->toHaveCount(1);

        [, $again] = fl_bfa_sent($h->brand->applyFigma(fl_bfa_body($h)));

        expect($again['data']['status'])->toBe('unchanged')
            ->and($h->writes)->toHaveCount(1);
        $h->cleanup();
    });

    it('refuses a «both» row left unchosen, and takes it once chosen', function () {
        $h = fl_bfa_harness(fl_fs_export('#112233'));
        $model = $h->brand->current();
        foreach ($model['colors'] as $i => $color) {
            if ($color['slug'] === 'brand-ink') {
                $model['colors'][$i]['hex'] = '#445566';
            }
        }
        $h->config['fieldsLibrary']['brand'] = BrandModel::toConfig($model);
        $row = $h->brand->figmaView()['rows'][0];
        [$refused, $refusal] = fl_bfa_sent($h->brand->applyFigma(fl_bfa_body($h)));
        [$taken] = fl_bfa_sent($h->brand->applyFigma(fl_bfa_body($h, ['color:brand-ink' => FoundationsMerge::TAKE])));

        expect($row['status'])->toBe(FoundationsMerge::BOTH)
            ->and($row['default'])->toBeNull()
            ->and($refused)->toBe(400)
            ->and($refusal['errors'][0]['message'])->toContain('choose take or keep')
            ->and($taken)->toBe(200)
            ->and(array_column($h->brand->current()['colors'], 'hex', 'slug')['brand-ink'])->toBe('#112233');
        $h->cleanup();
    });

    it('answers 409 with the fresh view when the Brand or the export changed since the page read them, writing nothing', function () {
        $h = fl_bfa_harness(fl_fs_export('#112233'));
        $stale = fl_bfa_body($h);
        [$version, $versionBody] = fl_bfa_sent($h->brand->applyFigma(['expectedVersion' => 'old'] + $stale));
        file_put_contents($h->exportPath, json_encode(fl_fs_export('#998877'), JSON_THROW_ON_ERROR));
        [$export, $exportBody] = fl_bfa_sent($h->brand->applyFigma($stale));

        expect([$version, $export])->toBe([409, 409])
            ->and($versionBody['errors'][0])->toMatchArray(['path' => 'expectedVersion', 'code' => 'version_conflict'])
            ->and($versionBody['data']['figma']['rows'][0]['figma'])->toBe('#112233')
            ->and($exportBody['errors'][0])->toMatchArray(['path' => 'exportStamp', 'code' => FoundationsExport::E_CHANGED])
            ->and($exportBody['data']['figma']['rows'][0]['figma'])->toBe('#998877')
            ->and($h->writes)->toBe([]);
        $h->cleanup();
    });

    it('refuses while read-only, a body of the wrong types and an export that no longer reads, writing nothing', function () {
        $h = fl_bfa_harness(fl_fs_export('#112233'));
        $body = fl_bfa_body($h);
        $answers = [
            'not an object' => fl_bfa_sent($h->brand->applyFigma('x'))[0],
            'choices a list' => fl_bfa_sent($h->brand->applyFigma(['choices' => ['take']] + $body))[0],
            'a choice of no kind' => fl_bfa_sent($h->brand->applyFigma(['choices' => ['color:brand-ink' => 'maybe']] + $body))[0],
            'no version' => fl_bfa_sent($h->brand->applyFigma(['expectedVersion' => null] + $body))[0],
            'no stamp' => fl_bfa_sent($h->brand->applyFigma(['exportStamp' => ''] + $body))[0],
        ];
        $h->canEdit = false;
        $answers['read-only'] = fl_bfa_sent($h->brand->applyFigma($body))[0];
        $h->canEdit = true;
        file_put_contents($h->exportPath, '{broken');
        $answers['export gone'] = fl_bfa_sent($h->brand->applyFigma($body))[0];

        expect($answers)->toBe(['not an object' => 400, 'choices a list' => 400, 'a choice of no kind' => 400, 'no version' => 400, 'no stamp' => 400, 'read-only' => 403, 'export gone' => 409])
            ->and($h->writes)->toBe([]);
        $h->cleanup();
    });

    it('still loads, and warns, when the CSS file cannot be written', function () {
        $h = fl_bfa_harness(fl_fs_export('#112233'));
        $h->brand->useCollaborators($h, static fn (): bool => true, $h, null, null, '/nonexistent-dir/fl.css', null, null, $h->exportPath);
        [$status, $body] = fl_bfa_sent($h->brand->applyFigma(fl_bfa_body($h)));

        expect($status)->toBe(200)
            ->and($body['data']['status'])->toBe('saved')
            ->and(array_column($body['warnings'], 'code'))->toContain(Brand::W_CSS_NOT_WRITTEN);
        $h->cleanup();
    });
});
