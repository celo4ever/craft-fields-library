<?php

use celo4ever\fieldslibrary\packages\ContentModelApplier;

require_once __DIR__ . '/support.php';
require_once dirname(__DIR__) . '/Packages/craft-double.php';

// An import owns only the Craft objects that carry its package's uids (SECURITY-REVIEW-2026-10.md F7): an object of
// the site that merely holds a handle the import derives is never rewritten or deleted. Craft's fields, entries and
// globals services are doubles over the site's objects that record every save and delete.

// Pre:  $name is a fixture with a package
// Post: returns the content model of its package
function fl_cma_model(string $name): array
{
    return json_decode((string) file_get_contents(fl_fg_fixture($name) . "/expected/package/{$name}/content-model.json"), true, 512, JSON_THROW_ON_ERROR);
}

afterEach(function () {
    Craft::$app = null;
});

describe('an import owns only its own uids', function () {
    it('reports the site\'s objects under the handles it derives, and applies none of the model when there is one', function () {
        $module = fl_cma_model('area-features');
        $global = fl_cma_model('area-nav');
        $calls = fl_cma_craft([
            ['entryType', 'site-0000-module', $module['entryType']['handle']],
            ['field', 'site-0000-dropdown', $module['presetField']['handle']],
            ['entryType', 'site-0000-item', $module['lists'][0]['entryType']['handle']],
            ['globalSet', 'site-0000-global', $global['globalSet']['handle']],
        ]);
        $log = [];
        $applier = new ContentModelApplier(static function (string $line) use (&$log): void {
            $log[] = $line;
        });

        expect($applier->conflicts($module))->toBe([
            'the field fl_area_features_dropdown exists and is not this package\'s (uid site-0000-dropdown).',
            'the entry type fl_area_features_module exists and is not this package\'s (uid site-0000-module).',
            'the entry type fl_area_features_feature_item exists and is not this package\'s (uid site-0000-item).',
        ])
            ->and($applier->conflicts($global))->toBe(['the global set fl_area_nav exists and is not this package\'s (uid site-0000-global).'])
            ->and($applier->apply($module))->toBeFalse()
            ->and($applier->apply($global))->toBeFalse()
            ->and($log)->toHaveCount(4)
            ->and($log[0])->toStartWith('STOP: the field fl_area_features_dropdown exists')
            ->and($calls->getArrayCopy())->toBe([]);
    });

    it('owns what carries the package\'s uid, so a rebuild finds no conflict, and removes only that', function () {
        $module = fl_cma_model('area-features');
        $global = fl_cma_model('area-nav');
        $own = [
            ['entryType', $module['entryType']['uid'], $module['entryType']['handle']],
            ['field', $module['presetField']['uid'], $module['presetField']['handle']],
            ['field', $module['lists'][0]['field']['uid'], $module['lists'][0]['field']['handle']],
            ['entryType', $module['lists'][0]['entryType']['uid'], $module['lists'][0]['entryType']['handle']],
        ];
        $foreign = [
            ['globalSet', 'site-0000-global', $global['globalSet']['handle']],
            ['field', 'site-0000-dropdown', $global['presetField']['handle']],
        ];
        $calls = fl_cma_craft([...$own, ...$foreign]);
        $applier = new ContentModelApplier();

        expect($applier->conflicts($module))->toBe([])
            ->and($applier->remove($global))->toBeTrue()
            ->and($calls->getArrayCopy())->toBe([])
            ->and($applier->remove($module))->toBeTrue()
            ->and($calls->getArrayCopy())->toBe([
                'deleteEntryType fl_area_features_module',
                'deleteField fl_area_features_features',
                'deleteEntryType fl_area_features_feature_item',
                'deleteField fl_area_features_dropdown',
            ]);
    });
});

describe('an import\'s group in the «New» menu', function () {
    it('takes its design system, the part of its entry type name before « · »', function () {
        expect(ContentModelApplier::groupFor('Area · Hero'))->toBe('Area')
            ->and(ContentModelApplier::groupFor('Ilumnia · Steps · Tab'))->toBe('Ilumnia');
    });

    it('takes «Imports» when its name names no design system', function () {
        expect(ContentModelApplier::groupFor('Hero'))->toBe(ContentModelApplier::IMPORTS_GROUP)
            ->and(ContentModelApplier::groupFor(' · Hero'))->toBe(ContentModelApplier::IMPORTS_GROUP);
    });
});

describe('a list\'s «New» button', function () {
    it('names its item, the part of the item entry type\'s name after the last « · », in lower case', function () {
        expect(ContentModelApplier::createButtonLabel('Key figures · Figure'))->toBe('New figure')
            ->and(ContentModelApplier::createButtonLabel('Home Pricing · Plan card'))->toBe('New plan card')
            ->and(ContentModelApplier::createButtonLabel('Ilumnia · Steps · Tab'))->toBe('New tab');
    });

    it('keeps an acronym as it is, and names a nameless item «New item»', function () {
        expect(ContentModelApplier::createButtonLabel('Help · FAQ'))->toBe('New FAQ')
            ->and(ContentModelApplier::createButtonLabel('Help · '))->toBe('New item');
    });
});
