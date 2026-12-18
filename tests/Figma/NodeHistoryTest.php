<?php

use celo4ever\fieldslibrary\figma\build\NodeHistory;

// Which build each node of an import came in (src/figma/build/NodeHistory.php): the lock's version and since, which
// the manifest's settingsVersion follows, so the preset install can tell a part that came after a preset was saved.

// Pre:  $ids are node ids
// Post: returns a lock's nodes map holding them
function fl_nh_nodes(array $ids): array
{
    return array_fill_keys($ids, ['base' => '1:1']);
}

it('starts at version 1 with no since, and counts a lock built before the history as version 1', function () {
    $first = NodeHistory::next(null, ['section', 'title']);

    expect($first)->toBe(['version' => 1, 'since' => []])
        ->and(NodeHistory::lock($first))->toBe([])
        ->and(NodeHistory::next(['nodes' => fl_nh_nodes(['section', 'title'])], ['section', 'title']))->toBe(['version' => 1, 'since' => []]);
});

it('puts every node the earlier lock lacks at the next version, one step a build, and keeps it there on an unchanged rebuild', function () {
    $grown = NodeHistory::next(['nodes' => fl_nh_nodes(['section', 'title'])], ['section', 'title', 'badge', 'icon']);
    $lock = ['nodes' => fl_nh_nodes(['section', 'title', 'badge', 'icon'])] + NodeHistory::lock($grown);

    expect($grown)->toBe(['version' => 2, 'since' => ['badge' => 2, 'icon' => 2]])
        ->and(NodeHistory::lock($grown))->toBe(['version' => 2, 'since' => ['badge' => 2, 'icon' => 2]])
        ->and(NodeHistory::next($lock, ['section', 'title', 'badge', 'icon']))->toBe($grown)
        ->and(NodeHistory::next($lock, ['section', 'title', 'badge', 'icon', 'caption']))->toBe(['version' => 3, 'since' => ['badge' => 2, 'caption' => 3, 'icon' => 2]]);
});

it('never lowers the version when a build takes the newest nodes out, and brings a node back at the next one', function () {
    $out = NodeHistory::next(['nodes' => fl_nh_nodes(['section', 'title', 'badge']), 'version' => 2, 'since' => ['badge' => 2]], ['section', 'title']);
    $back = NodeHistory::next(['nodes' => fl_nh_nodes(['section', 'title'])] + NodeHistory::lock($out), ['section', 'title', 'badge']);

    // A preset saved at version 2 never saw the badge that comes back: it must read above 2.
    expect($out)->toBe(['version' => 2, 'since' => []])
        ->and(NodeHistory::lock($out))->toBe(['version' => 2])
        ->and($back)->toBe(['version' => 3, 'since' => ['badge' => 3]]);
});
