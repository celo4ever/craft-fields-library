<?php

use celo4ever\fieldslibrary\helpers\StableUid;
use celo4ever\fieldslibrary\packages\ContentModelApplier;
use celo4ever\fieldslibrary\packages\PackageModel;
use celo4ever\fieldslibrary\packages\structure\ContentModelWriter;
use celo4ever\fieldslibrary\packages\structure\StructureDocument;

// The content guard where the content is (docs/specs/STRUCTURE-MODE.md §4.5): a structure package's migration compares
// the layouts Craft has installed with the model it applies, and stops before changing anything when a field it would
// take off a layout holds content on that site, wherever its document came from. Craft's services are doubles; the
// content lookup is given.

require_once dirname(__DIR__) . '/Packages/craft-double.php';
require_once __DIR__ . '/support.php';

// Pre:  none
// Post: returns the complete content model of the list fixture, without $drop (an element id at the top level)
function fl_ig_model(?string $drop = null): array
{
    $document = fl_sd_fixture('list');
    $document['root']['children'] = array_values(array_filter($document['root']['children'], static fn (array $child): bool => $child['id'] !== $drop));

    return PackageModel::complete('pricing-cards', ContentModelWriter::model(StructureDocument::read($document)));
}

// Pre:  $model is a complete model of pricing-cards
// Post: Craft's double holds its entry type and item type, their layouts the full fixture's
function fl_ig_installed(): ArrayObject
{
    $full = fl_ig_model();
    $layout = [StableUid::forFigmaImport('pricing-cards', 'layout:preset'), ...array_column($full['fields'], 'uid')];

    return fl_cma_craft([
        ['entryType', $full['entryType']['uid'], 'pricingCards', $layout],
        ['entryType', $full['lists'][0]['entryType']['uid'], 'pricingCardsPlan', array_column($full['lists'][0]['fields'], 'uid')],
    ]);
}

afterEach(function () {
    Craft::$app = null;
});

it('stops before anything changes when a field it takes off an installed layout holds content there, the Title tag field with the last title', function () {
    fl_ig_installed();
    $asked = [];
    $log = [];
    $places = [['elementId' => 7, 'kind' => 'entry', 'title' => 'Pricing', 'cpUrl' => null]];
    $applier = new ContentModelApplier(static function (string $line) use (&$log): void {
        $log[] = $line;
    }, null, static function (array $uids) use (&$asked, $places): array {
        $asked[] = $uids;

        return $places;
    });

    expect($applier->guard(fl_ig_model('headline')))->toBeFalse()
        ->and($asked)->toBe([[StableUid::forFigmaImport('pricing-cards', 'layout:fl_heading_tag'), StableUid::forFigmaImport('pricing-cards', 'layout:headline')]])
        ->and($log[0])->toStartWith('STOP: content is stored in what this migration takes off a layout')
        ->and($log[0])->toContain('Pricing');
});

it('passes when what it takes off holds nothing, or when it takes nothing off', function () {
    fl_ig_installed();
    $applier = new ContentModelApplier(null, null, static fn (array $uids): array => []);
    $asked = [];
    $counting = new ContentModelApplier(null, null, static function (array $uids) use (&$asked): array {
        $asked[] = $uids;

        return [];
    });

    expect($applier->guard(fl_ig_model('headline')))->toBeTrue()
        ->and($counting->guard(fl_ig_model()))->toBeTrue()
        ->and($asked)->toBe([]);
});

it('passes on a site where the package is not installed yet', function () {
    fl_cma_craft([]);

    expect((new ContentModelApplier(null, null, static fn (array $uids): array => [['elementId' => 1]]))->guard(fl_ig_model('headline')))->toBeTrue();
});
