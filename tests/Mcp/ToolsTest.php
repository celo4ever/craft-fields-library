<?php

use celo4ever\fieldslibrary\line\LineStore;
use celo4ever\fieldslibrary\mcp\Tools;
use celo4ever\fieldslibrary\presets\PresetVersion;

require_once __DIR__ . '/support.php';

// The CMS connector's tools (docs/figma/ASSEMBLY-LINE.md §12) over the home-entries import, its 14 problems checked
// (fl_ln_checked()) and its default preset stored: what Claude reads, the preset change it makes through the editor's
// write, the problem it resolves with a note and the check it asks for. None gives the verdict.

const FL_MCP_PRESET = 'fbb055a9-1957-4ef2-b7df-7f740d9b11a3';

it('offers six tools, reading or writing as each says, and none that gives a verdict, dismisses, adds or moves a problem', function () {
    $tools = Tools::definitions();
    $reads = array_column(array_filter($tools, static fn (array $tool): bool => $tool['annotations']['readOnlyHint']), 'name');

    expect(array_column($tools, 'name'))->toBe(['list_reviews', 'get_review', 'get_preset', 'update_preset', 'resolve_problem', 'request_check'])
        ->and($reads)->toBe(['list_reviews', 'get_review', 'get_preset'])
        ->and(array_filter($tools, static fn (array $tool): bool => ($tool['inputSchema']['type'] ?? null) !== 'object'))->toBe([])
        ->and(implode(' ', array_column($tools, 'name')))->not->toMatch('/verdict|dismiss|add|move|build/');
});

describe('the reviews', function () {
    it('lists the imports by file with their station, open problems and review page', function () {
        [$tools, $line] = fl_mcp_tools(fl_mcp_harness());
        fl_ln_checked($line);
        $files = fl_mcp_call($tools, 'list_reviews')['data'];
        $services = array_values(array_filter($files[0]['items'], static fn (array $item): bool => $item['handle'] === FL_LN_HANDLE))[0];

        expect(array_column($files, 'fileKey'))->toBe([FL_LN_FILE])
            ->and(count($files[0]['items']))->toBe(7)
            ->and($services)->toBe(['handle' => FL_LN_HANDLE, 'name' => 'Entries showcase', 'nodeId' => FL_LN_NODE, 'station' => 'check', 'openProblems' => 14, 'review' => '/admin/fields-library/imports/' . FL_LN_FILE . '/home-entries/review'])
            ->and(fl_mcp_call($tools, 'list_reviews', ['fileKey' => 'KrkP1G5sLn8BNfmwEgMTyo'])['data'][0]['items'])->toBe([]);
    });

    it('gives an import\'s report, recording nothing, and refuses an import the site does not have', function () {
        [$tools, $line, $tables] = fl_mcp_tools(fl_mcp_harness());
        fl_ln_checked($line);
        $events = count($tables->of(LineStore::EVENTS));
        $review = fl_mcp_call($tools, 'get_review', ['component' => FL_LN_HANDLE]);
        $unknown = fl_mcp_call($tools, 'get_review', ['component' => 'nope']);

        expect($review['error'])->toBeFalse()
            ->and($review['text'])->toStartWith('# Import review: “Entries showcase” (home-entries)')
            ->and($review['text'])->toContain('### #1 · contract.tree · error · open')
            ->and(count($tables->of(LineStore::EVENTS)))->toBe($events)
            ->and($unknown)->toMatchArray(['error' => true, 'text' => "invalid_value: No import 'nope' on this site: list_reviews names them."])
            ->and(fl_mcp_call($tools, 'get_review')['text'])->toBe('invalid_value: component is required: a non-empty string.');
    });
});

describe('the presets the review names (SECURITY-REVIEW-2026-11.md F21)', function () {
    it('reach only the import\'s default and the presets its unresolved problems link: another preset, even of the same component, is refused unread and unchanged', function () {
        $harness = fl_mcp_harness();
        $other = '00000000-0000-4000-8000-0000000000f1';
        $file = json_decode((string) file_get_contents(fl_fg_fixture(FL_LN_HANDLE . '/expected/package/' . FL_LN_HANDLE . '/presets/default.json')), true, 512, JSON_THROW_ON_ERROR);
        expect($harness->manager()->save(\celo4ever\fieldslibrary\presets\Preset::fromConfig($file['component'], $other, ['handle' => 'compact', 'name' => 'Compact', 'isDefault' => false, 'source' => 'default'] + $file))->ok)->toBeTrue();
        [$tools, $line] = fl_mcp_tools($harness);
        $version = PresetVersion::of($harness->manager()->byUid($other));
        $change = static fn (array $over): array => fl_mcp_call($tools, 'update_preset', $over + ['component' => FL_LN_HANDLE, 'preset' => $other, 'version' => $version, 'element' => 'articles', 'style' => ['gap' => '6']]);
        $outside = 'not_found: No preset ' . $other . " in the review of '" . FL_LN_HANDLE . "': get_review links its presets.";

        expect(fl_mcp_call($tools, 'get_preset', ['component' => FL_LN_HANDLE, 'preset' => $other])['text'])->toBe($outside)
            ->and(fl_mcp_call($tools, 'get_preset', ['preset' => $other])['text'])->toBe('invalid_value: component is required: a non-empty string.')
            ->and($change([])['text'])->toBe($outside)
            ->and(fl_mcp_call($tools, 'update_preset', ['preset' => $other, 'version' => $version, 'element' => 'articles', 'style' => ['gap' => '6']])['text'])->toBe('invalid_value: component is required: a non-empty string.')
            ->and(PresetVersion::of($harness->manager()->byUid($other)))->toBe($version);

        $ref = \celo4ever\fieldslibrary\line\ItemRef::ofImport(FL_LN_HANDLE, (array) fl_ln_catalog()->sourceOf(FL_LN_HANDLE));
        $problem = $line->addProblem($ref, 'The compact cards are too tight.', 'preset', 'articles', null, $other, 'lg', 7)->data;

        expect(fl_mcp_call($tools, 'get_preset', ['component' => FL_LN_HANDLE, 'preset' => $other])['error'])->toBeFalse()
            ->and($change([])['error'])->toBeFalse();

        $line->closeProblem($ref, (int) $problem['id'], 'resolved', 7);

        expect(fl_mcp_call($tools, 'get_preset', ['component' => FL_LN_HANDLE, 'preset' => $other])['text'])->toBe($outside);
    });
});

describe('the presets', function () {
    it('reads the import\'s default preset: its elements and version, an element\'s style and groups, and a group\'s values', function () {
        $harness = fl_mcp_harness();
        [$tools] = fl_mcp_tools($harness);
        $preset = fl_mcp_call($tools, 'get_preset', ['component' => FL_LN_HANDLE])['data'];
        $articles = fl_mcp_call($tools, 'get_preset', ['component' => FL_LN_HANDLE, 'element' => 'articles', 'group' => 'gap'])['data']['element'];

        expect($preset['preset'])->toBe(['uid' => FL_MCP_PRESET, 'name' => 'Default', 'component' => FL_LN_HANDLE, 'variant' => 'default', 'version' => PresetVersion::of($harness->manager()->byUid(FL_MCP_PRESET))])
            ->and(array_slice($preset['elements'], 0, 3))->toBe([['id' => 'section', 'label' => 'Home · Entries', 'parent' => null], ['id' => 'container', 'label' => 'Container', 'parent' => 'section'], ['id' => 'headingRow', 'label' => 'Heading row', 'parent' => 'container']])
            ->and($preset)->not->toHaveKey('element')
            ->and($articles['style'])->toBe(['imageWidth' => 'full', 'containerDisplay' => 'flex', 'flexDirection' => ['base' => 'column', 'lg' => 'row'], 'alignItems' => ['lg' => 'left'], 'gapX' => ['lg' => 'space-35'], 'gapY' => ['base' => 'lg', 'lg' => '0']])
            ->and($articles['breakpoints'])->toBe(['base', 'sm', 'md', 'lg', 'xl'])
            ->and($articles['groups']['centerX'])->toBe(['label' => 'Center horizontally', 'breakpoints' => ['base']])
            ->and($articles['groups']['gap'])->toMatchArray(['label' => 'Gap', 'exact' => 'length'])
            ->and($articles['groups']['gap']['values'])->toMatchArray(['0' => '0px', '6' => '24px', 'px' => '1px'])
            ->and($articles['groups']['maxWidth'])->not->toHaveKey('values');
    });

    it('refuses an unknown preset, element or group, and a call that names no preset', function () {
        [$tools] = fl_mcp_tools(fl_mcp_harness());

        expect(fl_mcp_call($tools, 'get_preset')['text'])->toBe('invalid_value: component is required: a non-empty string.')
            ->and(fl_mcp_call($tools, 'get_preset', ['component' => FL_LN_HANDLE, 'preset' => '00000000-0000-4000-8000-000000000000'])['text'])->toBe('not_found: No preset 00000000-0000-4000-8000-000000000000 in the review of \'' . FL_LN_HANDLE . '\': get_review links its presets.')
            ->and(fl_mcp_call($tools, 'get_preset', ['component' => FL_LN_HANDLE, 'element' => 'content'])['text'])->toBe("not_found: Preset " . FL_MCP_PRESET . " has no element 'content': its elements are listed without one.")
            ->and(fl_mcp_call($tools, 'get_preset', ['component' => FL_LN_HANDLE, 'element' => 'articles', 'group' => 'fontSize'])['text'])->toBe("not_found: Element 'articles' takes no group 'fontSize': its groups are listed without one.");
    });

    it('changes an element\'s style through the editor\'s write: groups replaced or removed, the others kept, a new version', function () {
        $harness = fl_mcp_harness();
        [$tools] = fl_mcp_tools($harness);
        $version = fl_mcp_call($tools, 'get_preset', ['component' => FL_LN_HANDLE, 'preset' => FL_MCP_PRESET])['data']['preset']['version'];
        $changed = fl_mcp_call($tools, 'update_preset', ['component' => FL_LN_HANDLE, 'preset' => FL_MCP_PRESET, 'version' => $version, 'element' => 'articles', 'style' => ['gap' => ['base' => '6', 'md' => '8'], 'flexDirection' => null]]);
        $stored = $harness->manager()->byUid(FL_MCP_PRESET);

        expect($changed['error'])->toBeFalse()
            ->and($changed['data'])->toBe(['preset' => FL_MCP_PRESET, 'version' => PresetVersion::of($stored), 'element' => ['id' => 'articles', 'style' => ['imageWidth' => 'full', 'containerDisplay' => 'flex', 'alignItems' => ['lg' => 'left'], 'gap' => ['base' => '6', 'md' => '8'], 'gapX' => ['lg' => 'space-35'], 'gapY' => ['base' => 'lg', 'lg' => '0']]]])
            ->and($changed['data']['version'])->not->toBe($version)
            ->and($stored->settings['nodes']['articles']['style'])->toBe(['imageWidth' => 'full', 'containerDisplay' => 'flex', 'alignItems' => ['lg' => 'left'], 'gap' => ['base' => '6', 'md' => '8'], 'gapX' => ['lg' => 'space-35'], 'gapY' => ['base' => 'lg', 'lg' => '0']])
            ->and($stored->settings['nodes']['title'])->toBe($harness->manager()->byUid(FL_MCP_PRESET)->settings['nodes']['title']);
    });

    it('refuses a stale version with the current one, a value the registry rejects, a style that is no object and a read-only site, saving nothing', function () {
        $harness = fl_mcp_harness();
        [$tools] = fl_mcp_tools($harness);
        $version = PresetVersion::of($harness->manager()->byUid(FL_MCP_PRESET));
        $change = static fn (array $over): array => fl_mcp_call($tools, 'update_preset', $over + ['component' => FL_LN_HANDLE, 'preset' => FL_MCP_PRESET, 'version' => $version, 'element' => 'articles', 'style' => ['gap' => '6']]);
        $stale = $change(['version' => str_repeat('0', 40)]);
        $invalid = $change(['style' => ['gap' => 'huge']]);
        $list = $change(['style' => ['6']]);
        $element = $change(['element' => 'content']);
        $harness->canEdit = false;
        $readOnly = $change([]);

        expect($stale['error'])->toBeTrue()
            ->and($stale['text'])->toStartWith('version_conflict: ')
            ->and($stale['text'])->toEndWith("The preset's current version is {$version}: read it again with get_preset.")
            ->and($invalid['text'])->toStartWith('invalid_value: ')
            ->and($list['text'])->toBe('invalid_value: style must be an object: group => value, or null to remove the group.')
            ->and($element['text'])->toBe('not_found: Preset ' . FL_MCP_PRESET . " has no element 'content'.")
            ->and($readOnly['text'])->toStartWith('read_only: ')
            ->and(PresetVersion::of($harness->manager()->byUid(FL_MCP_PRESET)))->toBe($version);
    });
});

describe('resolving and asking for a check', function () {
    it('resolves a problem with the note of what was changed, never another status', function () {
        [$tools, $line, $tables] = fl_mcp_tools(fl_mcp_harness());
        fl_ln_checked($line);
        $resolved = fl_mcp_call($tools, 'resolve_problem', ['component' => FL_LN_HANDLE, 'problem' => 1, 'note' => 'Added «Background» to Mobile, hidden there.', 'status' => 'dismissed']);
        $events = $tables->of(LineStore::EVENTS);

        expect($resolved['data'])->toBe(['problem' => ['id' => 1, 'status' => 'resolved'], 'station' => 'check', 'unresolved' => 13])
            ->and(json_decode(end($events)['data'], true))->toBe(['action' => 'resolved', 'problem' => 1, 'from' => 'open', 'note' => 'Added «Background» to Mobile, hidden there.'])
            ->and(end($events)['userId'])->toBe(7)
            ->and(fl_mcp_call($tools, 'resolve_problem', ['component' => FL_LN_HANDLE, 'problem' => 2])['text'])->toBe('invalid_value: note is required: a non-empty string.')
            ->and(fl_mcp_call($tools, 'resolve_problem', ['component' => FL_LN_HANDLE, 'problem' => '2', 'note' => 'x'])['text'])->toBe("invalid_value: problem must be a problem's id, an integer.")
            ->and(fl_mcp_call($tools, 'resolve_problem', ['component' => FL_LN_HANDLE, 'problem' => 99, 'note' => 'x'])['text'])->toBe('not_found: Figma node 93:38 of file 8VW2gunA28l3ZGMtMl1Y9X has no problem #99.');
    });

    it('answers a call that fails unexpectedly with the tool\'s error, and the next call as usual', function () {
        [$broken] = fl_mcp_tools(fl_mcp_harness(), null, static fn () => throw new LogicException('The sync broke.'));
        $failed = fl_mcp_call($broken, 'request_check', ['component' => FL_LN_HANDLE, 'note' => 'Fixed the gap.']);

        expect($failed['error'])->toBeTrue()
            ->and($failed['text'])->toBe('failed: request_check failed (LogicException: The sync broke.): try it again, or ask the developer to check the site.')
            ->and(fl_mcp_call($broken, 'list_reviews')['error'])->toBeFalse();
    });

    it('asks for a check: the request with its note on the line, the file synced where Figma can be read, and the review page', function () {
        [$offline, , $tables] = fl_mcp_tools(fl_mcp_harness());
        $request = fl_mcp_call($offline, 'request_check', ['component' => FL_LN_HANDLE, 'note' => 'Fixed the cards’ gap in the preset.']);
        $events = $tables->of(LineStore::EVENTS);
        [$online] = fl_mcp_tools(fl_mcp_harness(), null, static fn () => fl_ln_sync_source());
        $synced = fl_mcp_call($online, 'request_check', ['component' => FL_LN_HANDLE, 'note' => 'Bound the gap in Figma.']);

        expect($request['data'])->toBe(['station' => 'check', 'synced' => false, 'syncError' => 'Figma cannot be read from this site: set FIGMA_TOKEN in .env.', 'syncWarnings' => [], 'review' => '/admin/fields-library/imports/' . FL_LN_FILE . '/home-entries/review'])
            ->and([end($events)['type'], json_decode(end($events)['data'], true), end($events)['userId']])->toBe(['check_requested', ['note' => 'Fixed the cards’ gap in the preset.'], 7])
            ->and($synced['data']['synced'])->toBeTrue()
            ->and($synced['data']['syncError'])->toBeNull()
            ->and($synced['data']['syncWarnings'])->toBe(['Hero (92:30): sync.set.missing: The file has no node 92:30: it was deleted, or moved to another file.'])
            ->and(fl_mcp_call($offline, 'request_check', ['component' => FL_LN_HANDLE])['text'])->toBe('invalid_value: note is required: a non-empty string.');
    });
});
