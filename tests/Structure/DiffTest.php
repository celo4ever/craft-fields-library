<?php

use celo4ever\fieldslibrary\helpers\StableUid;
use celo4ever\fieldslibrary\packages\structure\StructureDiff;
use celo4ever\fieldslibrary\packages\structure\StructureDocument;

// What an Apply would drop (docs/specs/STRUCTURE-MODE.md §4.5 step 2): each content element whose field would go or change
// (gone, moved into or out of a list, or another kind of field), and each list gone, which becomes retired. The
// content guard checks these before anything is written.

require_once __DIR__ . '/support.php';

// Pre:  $case names a fixture
// Post: returns it read
function fl_df(string $case): array
{
    return StructureDocument::read(fl_sd_fixture($case));
}

it('drops nothing when the document is the same, or only boxes, tags and order change', function () {
    $old = fl_df('boxes');
    $new = $old;
    $new['root']['children'] = array_reverse($new['root']['children']);
    $new['root']['children'][0]['tag'] = 'aside';

    expect(StructureDiff::between($old, $old))->toBe(['fields' => [], 'lists' => [], 'retired' => []])
        ->and(StructureDiff::between($old, $new)['fields'])->toBe([]);
});

it('drops a content element that is gone, with its field\'s layout uid; an image\'s animation too', function () {
    $old = fl_df('image');
    $new = $old;
    array_pop($new['root']['children']);
    $diff = StructureDiff::between($old, $new);

    expect($diff['fields'])->toBe([
        ['id' => 'visual', 'reason' => 'gone', 'uid' => StableUid::forFigmaImport('image-block', 'layout:visual')],
        ['id' => 'visualAnimation', 'reason' => 'gone', 'uid' => StableUid::forFigmaImport('image-block', 'layout:visualAnimation')],
    ]);
});

it('drops a content element whose kind takes another field, since its stored value would change type', function () {
    $old = fl_df('texts');
    $new = $old;
    $new['root']['children'][1]['kind'] = 'richText';
    $new['root']['children'][1]['tag'] = 'div';
    $same = $old;
    $same['root']['children'][1]['tag'] = 'span';

    expect(StructureDiff::between($old, $new)['fields'])->toBe([['id' => 'intro', 'reason' => 'kind', 'uid' => StableUid::forFigmaImport('text-kinds', 'layout:intro')]])
        ->and(StructureDiff::between($old, $same)['fields'])->toBe([]);
});

it('drops a list\'s element by its item field\'s uid, and one moved out of the list', function () {
    $old = fl_df('list');
    $gone = $old;
    array_shift($gone['root']['children'][1]['item']['children']);
    $moved = $old;
    $moved['root']['children'][] = array_shift($moved['root']['children'][1]['item']['children']);

    expect(StructureDiff::between($old, $gone)['fields'])->toBe([['id' => 'planName', 'reason' => 'gone', 'uid' => StableUid::forFigmaImport('pricing-cards', 'list:plans:layout:planName')]])
        ->and(StructureDiff::between($old, $moved)['fields'])->toBe([['id' => 'planName', 'reason' => 'moved', 'uid' => StableUid::forFigmaImport('pricing-cards', 'list:plans:layout:planName')]]);
});

it('retires a list that is gone, by its Matrix field\'s uid, adding it to the document\'s retired lists once', function () {
    $old = fl_df('list');
    $new = $old;
    array_pop($new['root']['children']);
    $diff = StructureDiff::between($old, $new);
    $again = $new;
    $again['retired'] = [['prop' => 'plans']];

    expect($diff['lists'])->toBe([['id' => 'plans', 'uid' => StableUid::forFigmaImport('pricing-cards', 'list:plans'), 'entryType' => StableUid::forFigmaImport('pricing-cards', 'list:plans:entryType')]])
        ->and($diff['retired'])->toBe([['prop' => 'plans']])
        ->and(StructureDiff::between($old, $again)['retired'])->toBe([['prop' => 'plans']]);
});

it('keeps the old document\'s retired lists', function () {
    $old = fl_df('retired');

    expect(StructureDiff::between($old, $old)['retired'])->toBe([['prop' => 'oldPlans']]);
});

it('computes the retired lists itself: a retired list the client adds is ignored, and a list live again leaves them', function () {
    $old = fl_df('retired');
    $added = $old;
    $added['retired'][] = ['prop' => 'someoneElses'];
    $back = $old;
    $back['retired'] = [];
    $back['root']['children'][] = ['id' => 'oldPlans', 'kind' => 'list', 'label' => 'Old plans', 'preview' => 3, 'item' => ['id' => 'oldPlan', 'kind' => 'box', 'tag' => 'div', 'label' => 'Old plan', 'children' => []]];

    expect(StructureDiff::between($old, $added)['retired'])->toBe([['prop' => 'oldPlans']])
        ->and(StructureDiff::between($old, $back)['retired'])->toBe([]);
});
