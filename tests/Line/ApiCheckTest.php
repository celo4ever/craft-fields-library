<?php

use celo4ever\fieldslibrary\line\Ingest;
use celo4ever\fieldslibrary\line\ItemRef;
use celo4ever\fieldslibrary\line\Line;
use celo4ever\fieldslibrary\line\LineApi;

require_once __DIR__ . '/support.php';

// «Check automatically» from the CP (docs/figma/ASSEMBLY-LINE.md §9.25): the API hands the reviewer's browser the
// import's plan and its preview frame (measure), and records the check of the report the browser measured over the
// plan's and the verify sources, as figma/check does with a workspace's (check).

describe('the measurement of an import', function () {
    it('gives the browser the import\'s plan and its default preset\'s preview frame, under the Brand at its Figma file\'s values', function () {
        [$api] = fl_ln_api(null, null, true, null, null, null, static fn (string $fileKey): ?array => $fileKey === FL_LN_FILE ? [] : null);
        [$status, $body] = fl_la_sent($api->measure(FL_LN_FILE, FL_LN_NODE, null));

        expect($status)->toBe(200)
            ->and($body['data']['structure'])->toBe(fl_ln_plan()[0])
            ->and($body['data']['previewUrl'])->toBe('/admin/fields-library/preview/' . \celo4ever\fieldslibrary\line\Places::defaultPresetUid(FL_LN_HANDLE) . '?brand=figma');
    });

    it('measures an import of a file the Brand was not loaded from under the stored Brand', function () {
        [$api] = fl_ln_api(null, null, true, null, null, null, static fn (string $fileKey): ?array => null);

        expect(fl_la_sent($api->measure(FL_LN_FILE, FL_LN_NODE, null))[1]['data']['previewUrl'])->toBe('/admin/fields-library/preview/' . \celo4ever\fieldslibrary\line\Places::defaultPresetUid(FL_LN_HANDLE));
    });

    it('refuses an import without its plan with the command that makes it, and a node the line does not know', function () {
        [$api] = fl_ln_api(null, null, true, null, static fn (): ?array => null);
        [$status, $body] = fl_la_sent($api->measure(FL_LN_FILE, FL_LN_NODE, null));
        [$unknown] = fl_la_sent(fl_ln_api()[0]->measure(FL_LN_FILE, '9:9', null));

        expect($status)->toBe(409)
            ->and($body['errors'][0]['code'])->toBe(LineApi::E_NO_PLAN)
            ->and($body['errors'][0]['message'])->toContain('run php craft fields-library/figma/plan home-entries')
            ->and($unknown)->toBe(404);
    });

    it('refuses a plan of another Figma node than the import\'s', function () {
        $other = fl_ln_plan();
        $other[0]['source']['nodeId'] = '1:1';
        [$api] = fl_ln_api(null, null, true, null, static fn (): array => $other);

        expect(fl_la_sent($api->measure(FL_LN_FILE, FL_LN_NODE, null))[1]['errors'][0]['code'])->toBe(LineApi::E_NO_PLAN);
    });
});

describe('the check of what the browser measured', function () {
    it('reopens a measured problem resolved at the preset target that the stored preset still shows, the importer QA off as it ships (SECURITY-REVIEW-2026-11.md F9)', function () {
        [$api, $line] = fl_ln_api(null, null, true, null, null, null, null, false);
        $api->check(FL_LN_FILE, FL_LN_NODE, null, ['fidelity' => fl_ln_fidelity()], 7);
        $ref = ItemRef::ofImport(FL_LN_HANDLE, (array) fl_ln_catalog()->sourceOf(FL_LN_HANDLE));
        $measured = array_values(array_filter($line->problems($line->item($ref)['id']), static fn (array $p): bool => $p['source'] === 'fidelity'))[0];
        $line->closeProblem($ref, $measured['id'], 'resolved', 7);

        expect($measured['target'])->toBe('preset');

        [$status] = fl_la_sent($api->check(FL_LN_FILE, FL_LN_NODE, null, ['fidelity' => fl_ln_fidelity()], 7));
        $again = array_column($line->problems($line->item($ref)['id']), null, 'id')[$measured['id']];

        expect($status)->toBe(200)
            ->and($again['status'])->toBe('open');
    });

    it('records the plan\'s and the report\'s problems as figma/check records a workspace\'s', function () {
        [$api, $line] = fl_ln_api();
        [$status, $body] = fl_la_sent($api->check(FL_LN_FILE, FL_LN_NODE, null, ['fidelity' => fl_ln_fidelity()], 7));
        [, $console] = fl_ln_api();
        $ref = ItemRef::ofImport(FL_LN_HANDLE, (array) fl_ln_catalog()->sourceOf(FL_LN_HANDLE));
        [$structure, $styles, $content] = fl_ln_plan();
        $expected = $console->check($ref, Ingest::problems(FL_LN_HANDLE, $structure, $styles, $content, fl_ln_fidelity()), [...Line::PLAN_SOURCES, ...Line::VERIFY_SOURCES], 7);

        expect($status)->toBe(200)
            ->and($body['data']['result']['added'])->toBe($expected['added'])
            ->and(array_column($body['data']['view']['problems'], 'code'))->toBe(array_column($expected['problems'], 'code'))
            ->and(end($body['data']['view']['history']))->toMatchArray(['type' => 'checked', 'userId' => 7]);
    });

    it('records the looks the browser measured, as figma/check records a workspace\'s', function () {
        [$api] = fl_ln_api();
        [$status, $body] = fl_la_sent($api->check(FL_LN_FILE, FL_LN_NODE, null, ['fidelity' => fl_ln_fidelity_looks()], 7));

        expect($status)->toBe(200)
            ->and(array_values(array_intersect(array_column($body['data']['view']['problems'], 'code'), Ingest::LOOK_CODES)))->toEqualCanonicalizing(['fidelity.color.off', 'fidelity.type.off', 'fidelity.visibility.off']);
    });

    it('resolves on a second check what the browser no longer finds', function () {
        [$api] = fl_ln_api();
        $api->check(FL_LN_FILE, FL_LN_NODE, null, ['fidelity' => fl_ln_fidelity()], 7);
        $clean = fl_ln_fidelity();
        foreach ($clean['breakpoints'] as $bp => $at) {
            foreach ($at['nodes'] as $key => $node) {
                $clean['breakpoints'][$bp]['nodes'][$key]['ok'] = true;
            }
        }
        $clean['range'] = [];
        [, $body] = fl_la_sent($api->check(FL_LN_FILE, FL_LN_NODE, null, ['fidelity' => $clean], 7));
        $left = array_filter($body['data']['view']['problems'], static fn (array $p): bool => in_array($p['source'], Line::VERIFY_SOURCES, true) && in_array($p['status'], ['open', 'sent'], true));

        expect($body['data']['result']['resolved'])->toBeGreaterThan(0)
            ->and($left)->toBe([]);
    });

    it('records the keyboard focus the browser walked, and resolves on a second check the rings that now hold', function () {
        [$api] = fl_ln_api();
        [, $first] = fl_la_sent($api->check(FL_LN_FILE, FL_LN_NODE, null, ['fidelity' => fl_ln_fidelity_focus()], 7));
        $clean = fl_ln_fidelity_focus();
        foreach (['lg', 'base'] as $bp) {
            foreach ($clean['breakpoints'][$bp]['focus']['rings'] as $n => $ring) {
                $clean['breakpoints'][$bp]['focus']['rings'][$n] = ['checks' => [['prop' => 'style', 'brand' => 'solid', 'render' => 'solid', 'ok' => true]], 'ok' => true] + $ring;
            }
        }
        [, $second] = fl_la_sent($api->check(FL_LN_FILE, FL_LN_NODE, null, ['fidelity' => $clean], 7));
        $focus = static fn (array $body): array => array_column(array_filter($body['data']['view']['problems'], static fn (array $p): bool => $p['source'] === 'focus'), 'status', 'code');

        expect(array_count_values(array_column(array_filter($first['data']['view']['problems'], static fn (array $p): bool => $p['source'] === 'focus'), 'code')))->toBe(['focus.ring.off' => 2, 'focus.cut' => 1])
            ->and(array_unique(array_values($focus($second))))->toBe(['resolved']);
    });

    it('leaves the focus problems as they are when the browser could not walk the focus', function () {
        [$api] = fl_ln_api();
        $api->check(FL_LN_FILE, FL_LN_NODE, null, ['fidelity' => fl_ln_fidelity_focus()], 7);
        [, $body] = fl_la_sent($api->check(FL_LN_FILE, FL_LN_NODE, null, ['fidelity' => fl_ln_fidelity()], 7));
        $focus = array_filter($body['data']['view']['problems'], static fn (array $p): bool => $p['source'] === 'focus');

        expect($focus)->toHaveCount(3)
            ->and(array_unique(array_column($focus, 'status')))->toBe(['open']);
    });

    it('refuses a focus measure the plan\'s walk cannot give with 400, recording nothing', function () {
        $cases = [];
        $cases['a ring of a node the plan lacks'] = fl_ln_fidelity_focus();
        $cases['a ring of a node the plan lacks']['breakpoints']['lg']['focus']['rings'][0]['key'] = 'nowhere';
        $cases['a check of no ring property'] = fl_ln_fidelity_focus();
        $cases['a check of no ring property']['breakpoints']['lg']['focus']['rings'][0]['checks'][0]['prop'] = 'size';
        $cases['a cut by no node, tag or side'] = fl_ln_fidelity_focus();
        $cases['a cut by no node, tag or side']['breakpoints']['lg']['focus']['rings'][2]['cut']['by'] = '<b>x</b>';
        $cases['a breakpoint without the walk'] = fl_ln_fidelity_focus();
        unset($cases['a breakpoint without the walk']['breakpoints']['base']['focus']);
        $cases['a walk without its total'] = fl_ln_fidelity_focus();
        unset($cases['a walk without its total']['focus']);
        $cases['the rings\' contrast, which a page cannot photograph'] = fl_ln_fidelity_contrast();
        $cases['a breakpoint\'s contrast'] = fl_ln_fidelity_focus();
        $cases['a breakpoint\'s contrast']['breakpoints']['lg']['focus']['contrast'] = ['rings' => 3, 'within' => 3];
        $cases['a ring\'s contrast'] = fl_ln_fidelity_focus();
        $cases['a ring\'s contrast']['breakpoints']['lg']['focus']['rings'][0]['contrast'] = ['sides' => ['top' => 1, 'right' => 1, 'bottom' => 1, 'left' => 1], 'ok' => true, 'over' => null];
        $cases['rings that are no list'] = fl_ln_fidelity_focus();
        $cases['rings that are no list']['breakpoints']['lg']['focus']['rings'] = ['a' => $cases['rings that are no list']['breakpoints']['lg']['focus']['rings'][0]];

        foreach ($cases as $what => $fidelity) {
            [$api, $line] = fl_ln_api();
            [$status, $body] = fl_la_sent($api->check(FL_LN_FILE, FL_LN_NODE, null, ['fidelity' => $fidelity], 7));

            expect($status)->toBe(400, $what)
                ->and($body['errors'][0]['path'])->toBe('fidelity', $what)
                ->and($line->item(ItemRef::ofImport(FL_LN_HANDLE, (array) fl_ln_catalog()->sourceOf(FL_LN_HANDLE))))->toBeNull();
        }
    });

    it('refuses a report whose property, breakpoint or kind is no text with 400, recording nothing, never failing', function () {
        $prop = fl_ln_fidelity_looks();
        $prop['breakpoints']['lg']['looks']['nodes']['title']['checks'][1]['prop'] = [];
        $breakpoint = fl_ln_fidelity();
        $breakpoint['range'][0]['breakpoint'] = [];
        $kind = fl_ln_fidelity();
        $kind['range'][0]['problems'][0]['kind'] = [];
        $by = fl_ln_fidelity();
        $by['range'][0]['problems'][0]['kind'] = ['overflow'];

        foreach (['prop' => $prop, 'breakpoint' => $breakpoint, 'kind' => $kind, 'a kind list' => $by] as $what => $fidelity) {
            [$api, $line] = fl_ln_api();
            [$status, $body] = fl_la_sent($api->check(FL_LN_FILE, FL_LN_NODE, null, ['fidelity' => $fidelity], 7));

            expect($status)->toBe(400, $what)
                ->and($body['errors'][0]['path'])->toBe('fidelity', $what)
                ->and($line->item(ItemRef::ofImport(FL_LN_HANDLE, (array) fl_ln_catalog()->sourceOf(FL_LN_HANDLE))))->toBeNull();
        }
    });

    it('refuses a report of another shape', function () {
        [$api] = fl_ln_api();
        [$status, $body] = fl_la_sent($api->check(FL_LN_FILE, FL_LN_NODE, null, ['fidelity' => ['schema' => 'figma-fidelity@1', 'breakpoints' => []]], 7));

        expect($status)->toBe(400)
            ->and($body['errors'][0]['path'])->toBe('fidelity');
    });
});
