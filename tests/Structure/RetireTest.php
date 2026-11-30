<?php

use celo4ever\fieldslibrary\helpers\StableUid;
use celo4ever\fieldslibrary\packages\ContentModelApplier;
use celo4ever\fieldslibrary\packages\PackageModel;
use celo4ever\fieldslibrary\packages\PackageValidator;

// A retired list (docs/specs/STRUCTURE-MODE.md §4.1, §4.5 step 6): a list Structure mode removed is declared in
// content-model.json's 'retired', so the package's migration deletes its Matrix field and item entry type on every
// environment, and only while no live entry holds content in the field or of the item type anywhere (the content
// guard's own question, Usage::contentHolders()). Craft's services are doubles that record each delete.

require_once dirname(__DIR__) . '/Packages/craft-double.php';

// Pre:  none
// Post: returns a completed content model of package pricing-cards that retires the list 'plans'
function fl_rt_model(mixed $retired = [['prop' => 'plans']]): array
{
    return PackageModel::complete('pricing-cards', [
        'schema' => PackageModel::SCHEMA,
        'engine' => 'modules',
        'entryType' => ['handle' => 'pricingCards', 'name' => 'Pricing cards'],
        'presetField' => ['handle' => 'pricingCardsPreset', 'name' => 'Pricing cards Style'],
        'fields' => [],
        'retired' => $retired,
    ]);
}

afterEach(function () {
    Craft::$app = null;
});

it('deletes a retired list\'s Matrix field and item entry type, found by the uids its package derives, when the field holds no entry', function () {
    $calls = fl_cma_craft([
        ['field', StableUid::forFigmaImport('pricing-cards', 'list:plans'), 'pricingCardsPlans'],
        ['entryType', StableUid::forFigmaImport('pricing-cards', 'list:plans:entryType'), 'pricingCardsPlan'],
        ['field', 'site-0000-other', 'pricingCardsPlansCopy'],
    ]);

    expect((new ContentModelApplier(null, static fn (string $field, string $type): bool => false))->retire(fl_rt_model()))->toBeTrue()
        ->and($calls->getArrayCopy())->toBe(['deleteField pricingCardsPlans', 'deleteEntryType pricingCardsPlan']);
});

it('refuses to delete a retired list whose field still holds entries, deleting nothing', function () {
    $calls = fl_cma_craft([
        ['field', StableUid::forFigmaImport('pricing-cards', 'list:plans'), 'pricingCardsPlans'],
        ['entryType', StableUid::forFigmaImport('pricing-cards', 'list:plans:entryType'), 'pricingCardsPlan'],
    ]);
    $log = [];
    $applier = new ContentModelApplier(static function (string $line) use (&$log): void {
        $log[] = $line;
    }, static fn (string $field, string $type): bool => true);

    expect($applier->retire(fl_rt_model()))->toBeFalse()
        ->and($calls->getArrayCopy())->toBe([])
        ->and($log[0])->toStartWith('STOP: the retired list plans still holds content');
});

it('refuses while entries of its item entry type hold content elsewhere, the field empty, deleting nothing', function () {
    $calls = fl_cma_craft([
        ['field', StableUid::forFigmaImport('pricing-cards', 'list:plans'), 'pricingCardsPlans'],
        ['entryType', StableUid::forFigmaImport('pricing-cards', 'list:plans:entryType'), 'pricingCardsPlan'],
    ]);
    $asked = [];
    $applier = new ContentModelApplier(null, static function (string $field, string $type) use (&$asked): bool {
        $asked[] = [$field, $type];

        return $type === StableUid::forFigmaImport('pricing-cards', 'list:plans:entryType');
    });

    expect($applier->retire(fl_rt_model()))->toBeFalse()
        ->and($asked)->toBe([[StableUid::forFigmaImport('pricing-cards', 'list:plans'), StableUid::forFigmaImport('pricing-cards', 'list:plans:entryType')]])
        ->and($calls->getArrayCopy())->toBe([]);
});

it('skips a retired list already gone, and retires nothing without retired lists', function () {
    $calls = fl_cma_craft([]);
    $applier = new ContentModelApplier(null, static fn (string $field, string $type): bool => false);

    expect($applier->retire(fl_rt_model()))->toBeTrue()
        ->and($applier->retire(fl_rt_model([])))->toBeTrue()
        ->and($calls->getArrayCopy())->toBe([]);
});

it('validates the retired lists: a list of {prop}, none of them live', function () {
    $problems = static fn (array $model): array => array_column(PackageValidator::modelProblems('pricing-cards', $model, null), 'code');
    $live = fl_rt_model([['prop' => 'plans']]);
    $live['lists'] = [['prop' => 'plans', 'field' => ['handle' => 'pricingCardsPlans', 'name' => 'Plans'], 'entryType' => ['handle' => 'pricingCardsPlan', 'name' => 'Plan'], 'fields' => []]];
    $live['fields'] = [['kit' => 'list', 'field' => 'pricingCardsPlans', 'label' => 'Plans']];

    expect($problems(fl_rt_model()))->toBe([])
        ->and($problems(fl_rt_model('plans')))->toBe(['model.retired'])
        ->and($problems(fl_rt_model([['prop' => 'Plans!']])))->toBe(['model.retired'])
        ->and($problems(fl_rt_model([['prop' => 'plans', 'extra' => 1]])))->toBe(['model.retired'])
        ->and($problems($live))->toContain('model.retired');
});
