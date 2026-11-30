<?php

use celo4ever\fieldslibrary\figma\Rebuild;
use celo4ever\fieldslibrary\helpers\StableUid;
use celo4ever\fieldslibrary\packages\ContentGuard;
use celo4ever\fieldslibrary\packages\ContentModelApplier;
use celo4ever\fieldslibrary\packages\PackageInstaller;
use celo4ever\fieldslibrary\packages\PackageModel;

// The content guard of every site package (docs/specs/STRUCTURE-MODE.md §4.5): what a layout change takes off, where Craft
// applies it, and what a package owns. `craft up` applies the YAML before any content migration, so the handlers run
// where Craft applies the change; these tests hold their pure parts and the migration's comparison.

require_once __DIR__ . '/craft-double.php';

afterEach(function () {
    Craft::$app = null;
});

it('counts an element as taken off when the new layout drops it or bases its uid on another field', function () {
    $before = ['a' => 'field-1', 'b' => 'field-2', 'c' => 'field-3', 'd' => null];

    expect(ContentGuard::removed($before, ['a' => 'field-1', 'c' => 'field-9', 'd' => 'field-4']))->toBe(['b', 'c'])
        ->and(ContentGuard::removed($before, $before))->toBe([])
        ->and(ContentGuard::removed(['a' => 'field-1'], ['a' => null]))->toBe([]);
});

it('reads a stored layout config\'s custom field elements, leaving out every other element', function () {
    $config = json_encode(['tabs' => [
        ['elements' => [['type' => 'craft\\fieldlayoutelements\\entries\\EntryTitleField', 'uid' => 't'], ['type' => 'craft\\fieldlayoutelements\\CustomField', 'uid' => 'x', 'fieldUid' => 'f1']]],
        ['elements' => [['type' => 'craft\\fieldlayoutelements\\CustomField', 'uid' => 'y', 'fieldUid' => 'f2']]],
    ]]);

    expect(ContentGuard::storedFields($config))->toBe(['x' => 'f1', 'y' => 'f2'])
        ->and(ContentGuard::storedFields(null))->toBe([])
        ->and(ContentGuard::storedFields('not json'))->toBe([]);
});

it('owns each package\'s entry type or global set, its lists and their item types, and its retired lists', function () {
    $module = PackageModel::complete('news', [
        'entryType' => ['handle' => 'news'],
        'lists' => [['prop' => 'items', 'field' => ['handle' => 'newsItems'], 'entryType' => ['handle' => 'newsItem'], 'fields' => []]],
        'retired' => [['prop' => 'old']],
    ]);
    $global = PackageModel::complete('promo', ['globalSet' => ['handle' => 'promo']]);

    $owned = ContentGuard::ownership([$module, $global]);

    expect(array_keys($owned['owners']))->toBe([$module['entryType']['uid'], $module['lists'][0]['entryType']['uid'], $global['globalSet']['uid']])
        ->and(array_keys($owned['types']))->toBe([$module['entryType']['uid'], $module['lists'][0]['entryType']['uid'], ContentModelApplier::listTypeUid('news', 'old')])
        ->and(array_keys($owned['lists']))->toBe([$module['lists'][0]['field']['uid'], ContentModelApplier::listFieldUid('news', 'old')]);
});

it('stops an import whose rebuild moves a field holding content to another kind, and counts a list taken off by its entries', function () {
    $model = PackageModel::complete('teaser', [
        'entryType' => ['handle' => 'teaser'],
        'fields' => [['handle' => 'cta', 'field' => 'fl_link', 'label' => 'CTA', 'kit' => 'link']],
    ]);
    $cta = $model['fields'][0]['uid'];
    $gone = StableUid::forFigmaImport('teaser', 'layout:cards');
    fl_cma_craft([
        ['field', 'uid-link', 'fl_link'],
        ['field', 'uid-label', 'fl_simpleLabel'],
        ['matrix', 'uid-cards', 'teaserCards'],
        ['entryType', $model['entryType']['uid'], 'teaser', [StableUid::forFigmaImport('teaser', 'layout:preset') => 'uid-preset', $cta => 'uid-label', $gone => 'uid-cards']],
    ]);
    $asked = [];
    $applier = new ContentModelApplier(null, null, static function (array $layoutUids, array $listUids) use (&$asked): array {
        $asked[] = [$layoutUids, $listUids];

        return [['elementId' => 3, 'title' => 'Home']];
    });

    expect($applier->guard($model))->toBeFalse()
        ->and($asked)->toBe([[[$cta], ['uid-cards']]]);
});

it('names each object of the package the site lacks under its uid, and nothing once all are installed', function () {
    $model = PackageModel::complete('news', [
        'entryType' => ['handle' => 'news'],
        'presetField' => ['handle' => 'newsPreset'],
        'lists' => [['prop' => 'items', 'field' => ['handle' => 'newsItems'], 'entryType' => ['handle' => 'newsItem'], 'fields' => []]],
    ]);
    fl_cma_craft([['field', $model['presetField']['uid'], 'newsPreset'], ['entryType', $model['entryType']['uid'], 'news']]);
    $applier = new ContentModelApplier();

    expect($applier->missing($model))->toBe([
        "the field newsItems (uid {$model['lists'][0]['field']['uid']})",
        "the entry type newsItem (uid {$model['lists'][0]['entryType']['uid']})",
    ]);

    fl_cma_craft([
        ['field', $model['presetField']['uid'], 'newsPreset'],
        ['entryType', $model['entryType']['uid'], 'news'],
        ['matrix', $model['lists'][0]['field']['uid'], 'newsItems'],
        ['entryType', $model['lists'][0]['entryType']['uid'], 'newsItem'],
    ]);

    expect($applier->missing($model))->toBe([]);
});

it('stops a read-only migration whose YAML lacks one of the package\'s objects, writing nothing', function () {
    $log = [];

    expect(PackageInstaller::installed('news', ['the entry type news (uid x)'], static function (string $line) use (&$log): void {
        $log[] = $line;
    }))->toBeFalse()
        ->and($log)->toBe(['STOP: config/project lacks the entry type news (uid x). Deploy config/project from the environment that built this package, then run php craft up again.']);
});

it('refuses at the plan and the build an import rebuild that would take content off the block (launch bug F1)', function () {
    $model = ['component' => 'teaser', 'entryType' => ['handle' => 'teaser'], 'presetField' => ['handle' => 'teaserPreset'], 'fields' => [['handle' => 'title', 'field' => 'fl_simpleLabel', 'label' => 'Title', 'kit' => 'text']]];
    $complete = PackageModel::complete('teaser', $model);
    $gone = StableUid::forFigmaImport('teaser', 'layout:summary');
    fl_cma_craft([
        ['field', 'uid-label', 'fl_simpleLabel'],
        ['entryType', $complete['entryType']['uid'], 'teaser', [$complete['fields'][0]['uid'] => 'uid-label', $gone => 'uid-label']],
    ]);
    $holding = new ContentModelApplier(null, null, static fn (array $layoutUids, array $listUids): array => $layoutUids === [$gone] ? [['elementId' => 4, 'title' => 'Home']] : []);
    $empty = new ContentModelApplier(null, null, static fn (array $layoutUids, array $listUids): array => []);

    expect(Rebuild::siteRefusals($model, $holding))->toBe(['content is stored in what this rebuild takes off the block, or moves to another kind of field (Home). Keep those layers in Figma and hide them in a preset instead, or move the content first.'])
        ->and(Rebuild::siteRefusals($model, $empty))->toBe([]);
});

it('gives each refusal of an import its own way out: another handle for a handle the site holds, the content kept for a loss', function () {
    $model = ['component' => 'teaser', 'entryType' => ['handle' => 'teaser'], 'presetField' => ['handle' => 'teaserPreset'], 'fields' => [['handle' => 'title', 'field' => 'fl_simpleLabel', 'label' => 'Title', 'kit' => 'text']]];
    fl_cma_craft([['entryType', 'uid-other', 'teaser']]);

    expect(Rebuild::siteRefusals($model, new ContentModelApplier(null, null, static fn (): array => [])))->toBe([
        "the entry type teaser exists and is not this package's (uid uid-other). Pull it again under another handle: php craft fields-library/figma/pull <url> --handle=<handle>.",
    ]);
});
