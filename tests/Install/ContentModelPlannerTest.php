<?php

use celo4ever\fieldslibrary\install\ContentModel;
use celo4ever\fieldslibrary\install\ContentModelPlanner;

// What a fresh install creates (docs/specs/P5-INSTALL.md §2): everything on an empty site, nothing on the
// reference site, the site's own items (and uids) where a handle already exists, nothing at all on a
// type conflict; and the home page's entry published, so '/' renders it.

// Pre:  none
// Post: returns the bundled model, loaded once
function fl_inp_model(): ContentModel
{
    static $model = null;

    return $model ??= ContentModel::load();
}

// Pre:  none
// Post: returns the $existing shape of a site that holds every bundled item under its bundled uid
function fl_inp_reference_site(ContentModel $model): array
{
    $existing = [];
    foreach (ContentModel::KINDS as $kind) {
        foreach ($model->items($kind) as $uid => $item) {
            $existing[$kind][$uid] = ['handle' => $item['handle']] + ($kind === ContentModel::FIELDS ? ['type' => $item['type']] : []);
        }
    }

    return $existing;
}

// Pre:  $plan is a ContentModelPlanner::plan() result
// Post: returns its step with $kind and $handle
function fl_inp_step(array $plan, string $kind, string $handle): array
{
    foreach ($plan['steps'] as $step) {
        if ($step['kind'] === $kind && $step['handle'] === $handle) {
            return $step;
        }
    }
    throw new RuntimeException("no step {$kind} {$handle}");
}

describe('ContentModelPlanner::plan', function () {
    it('creates every item under its bundled uid on an empty site', function () {
        $model = fl_inp_model();
        $plan = ContentModelPlanner::plan($model, [], null);

        expect($plan['conflicts'])->toBe([])
            ->and($plan['uidMap'])->toBe([])
            ->and(count($plan['steps']))->toBe(count($model->order()))
            ->and(array_unique(array_column($plan['steps'], 'action')))->toBe([ContentModelPlanner::CREATE]);
        foreach ($plan['steps'] as $step) {
            expect($step['targetUid'])->toBe($step['uid'])
                ->and($step['config'])->toBe($model->item($step['kind'], $step['uid']));
        }
    });

    it('creates nothing on the reference site', function () {
        $model = fl_inp_model();
        $plan = ContentModelPlanner::plan($model, fl_inp_reference_site($model), $model->volume['uid']);

        expect($plan['conflicts'])->toBe([])
            ->and($plan['uidMap'])->toBe([])
            ->and(array_unique(array_column($plan['steps'], 'action')))->toBe([ContentModelPlanner::EXISTS])
            ->and(array_filter(array_column($plan['steps'], 'config')))->toBe([]);
    });

    it("keeps a site's item with the same handle and points the created items at its uid", function () {
        $model = fl_inp_model();
        $bundled = $model->uidOf(ContentModel::FIELDS, 'fl_simpleLabel');
        $sites = '99999999-9999-4999-8999-999999999999';
        $plan = ContentModelPlanner::plan($model, [ContentModel::FIELDS => [$sites => ['handle' => 'fl_simpleLabel', 'type' => 'craft\\fields\\PlainText']]], null);

        $label = fl_inp_step($plan, ContentModel::FIELDS, 'fl_simpleLabel');
        $chip = fl_inp_step($plan, ContentModel::FIELDS, 'fl_chip_field');
        $faq = fl_inp_step($plan, ContentModel::ENTRY_TYPES, 'fl_faq');
        $faqFields = array_column(ContentModel::unpack($faq['config']['fieldLayouts'])[array_key_first($faq['config']['fieldLayouts'])]['tabs'][0]['elements'], 'fieldUid');

        expect($label['action'])->toBe(ContentModelPlanner::EXISTS)
            ->and($label['targetUid'])->toBe($sites)
            ->and($plan['uidMap'])->toBe([$bundled => $sites])
            ->and($chip['action'])->toBe(ContentModelPlanner::CREATE)
            ->and(json_encode($chip['config']))->toContain($sites)->not->toContain($bundled)
            ->and($faqFields)->toContain($sites)->not->toContain($bundled);
    });

    it('reports a conflict when a field handle is taken by another field type', function () {
        $model = fl_inp_model();
        $plan = ContentModelPlanner::plan($model, [ContentModel::FIELDS => ['99999999-9999-4999-8999-999999999999' => ['handle' => 'fl_image', 'type' => 'craft\\fields\\PlainText']]], null);

        expect($plan['conflicts'])->toHaveCount(1)
            ->and($plan['conflicts'][0])->toContain('fl_image')
            ->and(fl_inp_step($plan, ContentModel::FIELDS, 'fl_image')['action'])->toBe(ContentModelPlanner::CONFLICT);
    });

    it('reports a kit rich text field the site has as plain text as an upgrade to CKEditor, not a conflict', function () {
        $model = fl_inp_model();
        $site = fl_inp_reference_site($model);
        $inline = (string) $model->uidOf(ContentModel::FIELDS, 'fl_inline_text');
        $site[ContentModel::FIELDS][$inline]['type'] = 'craft\\fields\\PlainText';
        $plan = ContentModelPlanner::plan($model, $site, $model->volume['uid']);
        $step = fl_inp_step($plan, ContentModel::FIELDS, 'fl_inline_text');

        expect($plan['conflicts'])->toBe([])
            ->and($step['action'])->toBe(ContentModelPlanner::UPGRADE)
            ->and($step['reason'])->toContain('fields-library/install/ckeditor')
            ->and($step['config'])->toBeNull();
    });

    it('plans the plain text model of a site without CKEditor against itself as complete', function () {
        $plain = \celo4ever\fieldslibrary\richtext\RichTextFields::plainModel(fl_inp_model());
        $plan = ContentModelPlanner::plan($plain, fl_inp_reference_site($plain), $plain->volume['uid']);

        expect($plan['conflicts'])->toBe([])
            ->and(array_unique(array_column($plan['steps'], 'action')))->toBe([ContentModelPlanner::EXISTS]);
    });

    it("rewrites the asset fields' volume references to the site's volume", function () {
        $model = fl_inp_model();
        $volume = '88888888-8888-4888-8888-888888888888';
        $plan = ContentModelPlanner::plan($model, [], $volume);
        $image = fl_inp_step($plan, ContentModel::FIELDS, 'fl_image')['config'];

        expect($plan['uidMap'])->toBe([$model->volume['uid'] => $volume])
            ->and($image['settings']['sources'])->toBe(["volume:{$volume}"])
            ->and($image['settings']['defaultUploadLocationSource'])->toBe("volume:{$volume}");
    });

    it('rewrites values only, never keys', function () {
        $map = ['aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa' => 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb'];

        expect(ContentModelPlanner::remap(['aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa' => 'volume:aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'n' => 3], $map))
            ->toBe(['aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa' => 'volume:bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb', 'n' => 3]);
    });
});

describe('ContentModelPlanner::planSections', function () {
    it('creates the home page, the pages and the posts channel on a site without them', function () {
        $steps = ContentModelPlanner::planSections([]);

        expect(array_column($steps, 'role'))->toBe(['home', 'pages', 'posts'])
            ->and(array_column($steps, 'action'))->toBe([ContentModelPlanner::CREATE, ContentModelPlanner::CREATE, ContentModelPlanner::CREATE])
            ->and(array_column($steps, 'holder'))->toBe(['home', 'pages', 'posts'])
            ->and($steps[0]['section'])->toMatchArray(['type' => 'single', 'uriFormat' => '__home__', 'template' => '_page.twig', 'entryType' => 'fl_engine_module'])
            ->and($steps[1]['section'])->toMatchArray(['type' => 'structure', 'uriFormat' => '{parent.uri}/{slug}', 'template' => '_page.twig', 'entryType' => 'fl_engine_module'])
            ->and($steps[2]['section'])->toMatchArray(['type' => 'channel', 'template' => '_post.twig', 'entryType' => 'fl_post']);
    });

    it('creates only the pages on the reference site, whose one page section is the home', function () {
        $steps = ContentModelPlanner::planSections([
            ['handle' => 'homie', 'entryTypes' => ['fl_engine_module'], 'uriFormats' => ['__home__']],
            ['handle' => 'flPosts', 'entryTypes' => ['fl_post'], 'uriFormats' => ['fl-posts/{slug}']],
        ]);

        expect(array_column($steps, 'action'))->toBe([ContentModelPlanner::EXISTS, ContentModelPlanner::CREATE, ContentModelPlanner::EXISTS])
            ->and(array_column($steps, 'holder'))->toBe(['homie', 'pages', 'flPosts']);
    });

    it('leaves the pages to a section of the site\'s own made of blocks, other than the home', function () {
        $steps = ContentModelPlanner::planSections([
            ['handle' => 'homie', 'entryTypes' => ['fl_engine_module'], 'uriFormats' => ['__home__']],
            ['handle' => 'landing', 'entryTypes' => ['fl_engine_module'], 'uriFormats' => ['{slug}']],
            ['handle' => 'flPosts', 'entryTypes' => ['fl_post'], 'uriFormats' => ['fl-posts/{slug}']],
        ]);

        expect(array_column($steps, 'action'))->toBe([ContentModelPlanner::EXISTS, ContentModelPlanner::EXISTS, ContentModelPlanner::EXISTS])
            ->and(array_column($steps, 'reason'))->toBe(["section 'homie'", "section 'landing'", "section 'flPosts'"])
            ->and(array_column($steps, 'holder'))->toBe(['homie', 'landing', 'flPosts']);
    });

    it('leaves the pages role to a section whose pages have their own addresses: not a single, a section without URLs or a home elsewhere', function () {
        $steps = ContentModelPlanner::planSections([
            ['handle' => 'home', 'entryTypes' => ['fl_engine_module'], 'uriFormats' => ['home']],
            ['handle' => 'demo', 'entryTypes' => ['fl_engine_module'], 'uriFormats' => ['demo']],
            ['handle' => 'blocks', 'entryTypes' => ['fl_engine_module'], 'uriFormats' => []],
        ]);

        expect(array_column($steps, 'role'))->toBe(['home', 'pages', 'posts'])
            ->and($steps[1]['action'])->toBe(ContentModelPlanner::CREATE)
            ->and($steps[1]['holder'])->toBe('pages');
    });

    it('skips a role whose handle another section holds', function () {
        $steps = ContentModelPlanner::planSections([
            ['handle' => 'home', 'entryTypes' => ['page'], 'uriFormats' => ['home']],
            ['handle' => 'pages', 'entryTypes' => ['page'], 'uriFormats' => ['{slug}']],
        ]);

        expect(array_column($steps, 'action'))->toBe([ContentModelPlanner::SKIP, ContentModelPlanner::SKIP, ContentModelPlanner::CREATE])
            ->and(array_column($steps, 'holder'))->toBe([null, null, 'posts']);
    });
});

// Craft creates a single's entry in the essentials scenario, which sets no post date: the entry stays
// pending and '/' answers 404 (the reference site needed site migration m261015_000006 for this).
describe('ContentModelPlanner::planHomeEntry', function () {
    it('publishes the entry of a home section this run creates', function () {
        expect(ContentModelPlanner::planHomeEntry(null)['action'])->toBe(ContentModelPlanner::PUBLISH);
    });

    it('publishes an enabled page entry with no post date, as Craft creates it', function () {
        $decision = ContentModelPlanner::planHomeEntry(['id' => 3, 'type' => 'fl_engine_module', 'enabled' => true, 'hasPostDate' => false]);

        expect($decision)->toBe(['action' => ContentModelPlanner::PUBLISH, 'reason' => 'entry #3 has no post date']);
    });

    it('keeps an entry that has a post date, so a second run changes nothing', function () {
        expect(ContentModelPlanner::planHomeEntry(['id' => 3, 'type' => 'fl_engine_module', 'enabled' => true, 'hasPostDate' => true])['action'])
            ->toBe(ContentModelPlanner::EXISTS);
    });

    it("leaves a disabled entry and the site's own home page alone", function () {
        $disabled = ContentModelPlanner::planHomeEntry(['id' => 3, 'type' => 'fl_engine_module', 'enabled' => false, 'hasPostDate' => false]);
        $foreign = ContentModelPlanner::planHomeEntry(['id' => 7, 'type' => 'homepage', 'enabled' => true, 'hasPostDate' => false]);

        expect($disabled)->toBe(['action' => ContentModelPlanner::SKIP, 'reason' => 'entry #3 is disabled'])
            ->and($foreign['action'])->toBe(ContentModelPlanner::SKIP)
            ->and($foreign['reason'])->toContain("'homepage'");
    });

    it('targets the entry type the home role creates', function () {
        expect(ContentModelPlanner::SECTIONS['home']['entryType'])->toBe('fl_engine_module')
            ->and(ContentModelPlanner::SECTIONS['home']['type'])->toBe('single')
            ->and(ContentModelPlanner::SECTIONS['posts']['type'])->toBe('channel');
    });
});
