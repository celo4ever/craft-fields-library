<?php

use celo4ever\fieldslibrary\render\resolvers\EntriesResolver;
use celo4ever\fieldslibrary\render\SiteReader;
use celo4ever\fieldslibrary\tests\Render\Support\FakeElement;
use celo4ever\fieldslibrary\tests\Render\Support\FakeQuery;

// The 'entries' resolver (render\resolvers\EntriesResolver): a block's manual selection, or the latest entries of its
// source section.

const FL_ER_PROP = ['source' => 'fl_entries_source'];

// Pre:  $fields overrides the block's fields
// Post: returns an Entries block of the source section 'posts', 3 at a time, the latest first
function fl_er_block(array $fields = []): FakeElement
{
    return new FakeElement(7, 'fl_entries_module', $fields + [
        'fl_entries_mode' => false,
        'fl_entries_source' => 'posts',
        'fl_entries_limit' => '3',
        'fl_entries_manual' => new FakeQuery([]),
    ]);
}

// Pre:  $calls collects the section query's calls
// Post: returns a resolver whose section query gives 'all'
function fl_er_resolver(array &$calls): EntriesResolver
{
    return new EntriesResolver(static function (string $section, int $limit, array $with) use (&$calls): array {
        $calls[] = [$section, $limit, $with];

        return ['all'];
    });
}

it('lists the latest entries of the source section, at most the limit', function () {
    $calls = [];

    expect(fl_er_resolver($calls)->resolve(new SiteReader(), fl_er_block(), FL_ER_PROP, ['fl_image']))->toBe(['all'])
        ->and($calls)->toBe([['posts', 3, ['fl_image']]]);
});

it('lists a manual selection whole, and nothing without a source', function () {
    $calls = [];
    $resolver = fl_er_resolver($calls);
    $manual = fl_er_block(['fl_entries_mode' => true, 'fl_entries_manual' => new FakeQuery([new FakeElement(9, 'fl_post', [])])]);
    $none = fl_er_block(['fl_entries_source' => null]);

    expect($resolver->resolve(new SiteReader(), $manual, FL_ER_PROP, []))->toHaveCount(1)
        ->and($resolver->resolve(new SiteReader(), $none, FL_ER_PROP, []))->toBe([])
        ->and($calls)->toBe([]);
});
