<?php

use celo4ever\fieldslibrary\figma\toolkit\Workspace;
use celo4ever\fieldslibrary\helpers\StableUid;
use celo4ever\fieldslibrary\line\Ingest;
use celo4ever\fieldslibrary\line\Line;
use celo4ever\fieldslibrary\line\Places;
use celo4ever\fieldslibrary\line\Problem;

require_once __DIR__ . '/support.php';

// The automatic problems of an import (docs/figma/ASSEMBLY-LINE.md §2): the warnings and errors of the plan's three
// documents and the verify report's node boxes and range problems, each with its source, default target, place and
// stable key, over the real plan of the installed home-entries import.

// Pre:  $drafts are Ingest::problems()
// Post: returns the drafts keyed by '<code> <node or figma layer> <breakpoint>'
function fl_ig_by(array $drafts): array
{
    $by = [];
    foreach ($drafts as $draft) {
        $by[$draft['code'] . ' ' . ($draft['cmsNode'] ?? $draft['figmaNodeId'] ?? '-') . ' ' . ($draft['breakpoint'] ?? '-')] = $draft;
    }

    return $by;
}

describe('a problem\'s vocabulary', function () {
    it('starts each source at its target: the design for the contract and Interpret, the importer for the rest', function () {
        expect(array_map(static fn (string $s): string => Problem::defaultTarget($s), array_combine(array_keys(array_filter(Problem::SOURCES)), array_keys(array_filter(Problem::SOURCES)))))->toBe([
            'contract' => 'figma', 'interpret' => 'figma', 'translate' => 'importer', 'model' => 'importer', 'fidelity' => 'importer', 'range' => 'importer', 'focus' => 'importer', 'contrast' => 'preset',
        ])
            ->and(fn () => Problem::defaultTarget('manual'))->toThrow(InvalidArgumentException::class)
            ->and(array_keys(Problem::TARGETS))->toBe(['figma', 'preset', 'importer'])
            ->and(Problem::STATUSES)->toBe(['open', 'sent', 'resolved', 'dismissed'])
            ->and(Problem::UNRESOLVED)->toBe(['open', 'sent'])
            ->and(Problem::CLOSING)->toBe(['resolved', 'dismissed']);
    });
});

describe('the plan\'s issues', function () {
    it('takes a real plan\'s warnings and errors and none of its infos, and nothing from a missing verify report', function () {
        foreach (glob(fl_fg_fixture('home-*'), GLOB_ONLYDIR) ?: [] as $dir) {
            $read = static fn (string $name): array => json_decode((string) file_get_contents("{$dir}/expected/{$name}.json"), true);
            $issues = array_merge(...array_map(static fn (string $name): array => $read($name)['issues'] ?? [], ['structure', 'styles', 'content']));
            $listed = array_values(array_filter($issues, static fn (array $issue): bool => $issue['severity'] !== 'info'));

            expect(array_column(Ingest::problems(basename($dir), $read('structure'), $read('styles'), $read('content'), null), 'code'))->toBe(array_column($listed, 'code'), basename($dir));
        }
    });

    it('takes every warning and error, info left out, in document order, each with its source and default target', function () {
        [$structure, $styles, $content] = fl_ln_plan();
        $drafts = Ingest::problems(FL_LN_HANDLE, $structure, $styles, $content, null);

        expect(array_map(static fn (array $d): string => "{$d['source']} {$d['code']} → {$d['target']}", $drafts))->toBe([
            'contract contract.tree → figma',
            'interpret interpret.layer.unsupported → figma',
            'contract contract.layout → figma',
            'translate translate.grid.align → importer',
            'contract contract.token → figma',
            'translate translate.text.fills → importer',
            'translate translate.preset.extra → importer',
            'model model.list.empty → importer',
        ]);
    });

    it('places each issue: its node, its breakpoint, its Figma layer and the preset it is seen in', function () {
        [$structure, $styles, $content] = fl_ln_plan();
        $by = fl_ig_by(Ingest::problems(FL_LN_HANDLE, $structure, $styles, $content, null));
        $default = StableUid::forComponentPreset(FL_LN_HANDLE, 'default');
        $place = static fn (array $d): array => [$d['cmsNode'], $d['breakpoint'], $d['figmaNodeId'], $d['presetUid']];

        expect($place($by['contract.tree I93:29;93:7 -']))->toBe([null, null, 'I93:29;93:7', null])
            ->and($place($by['interpret.layer.unsupported I93:29;93:999 -']))->toBe([null, null, 'I93:29;93:999', null])
            ->and($place($by['contract.layout articles -']))->toBe(['articles', null, '93:28', $default])
            // A breakpoint picks the node's layer of that version; none, its widest version's.
            ->and($place($by['translate.grid.align article base']))->toBe(['article', 'base', '143:140', $default])
            ->and($place($by['contract.token title -']))->toBe(['title', null, 'I93:29;93:3', $default])
            // A style variant's issue is seen in that variant's preset.
            ->and($place($by['translate.text.fills heading lg']))->toBe(['heading', 'lg', '93:25', StableUid::forComponentPreset(FL_LN_HANDLE, 'dark')])
            ->and($place($by['translate.preset.extra 93:9999 -']))->toBe([null, null, '93:9999', StableUid::forComponentPreset(FL_LN_HANDLE, 'dark')])
            ->and($place($by['model.list.empty article -']))->toBe(['article', null, '93:29', $default]);
    });

    it('keeps the importer\'s text: the message, and a contract issue\'s fix', function () {
        [$structure, $styles, $content] = fl_ln_plan();
        $by = fl_ig_by(Ingest::problems(FL_LN_HANDLE, $structure, $styles, $content, null));

        expect($by['contract.layout articles -']['message'])->toBe('C8 · S3: “Articles” has a maximum width.')
            ->and($by['contract.layout articles -']['fix'])->toBe('Let “Articles” fill instead of capping it.')
            ->and($by['contract.layout articles -']['severity'])->toBe('warning')
            ->and($by['translate.grid.align article base']['fix'])->toBeNull();
    });

    it('makes the findings of one key one problem: the first one\'s place, the most severe, both messages and fixes', function () {
        [$structure, $styles, $content] = fl_ln_plan();
        $tokens = array_values(array_filter(Ingest::problems(FL_LN_HANDLE, $structure, $styles, $content, null), static fn (array $d): bool => $d['code'] === 'contract.token'));

        expect($tokens)->toHaveCount(1)
            ->and($tokens[0]['message'])->toBe("C4 · S2: the padding of 13 px is bound to no spacing variable.\nC4 · S2: the gap of 7 px is bound to no spacing variable.")
            ->and($tokens[0]['fix'])->toBe("Bind its padding (13 px) to a spacing variable.\nBind its gap (7 px) to a spacing variable.")
            ->and($tokens[0]['severity'])->toBe('error')
            ->and($tokens[0]['key'])->toBe(Problem::key('contract', 'contract.token', 'title', null));
    });

    it('keys a problem by its source, code, node and breakpoint, the Figma layer standing for a node the plan lacks', function () {
        [$structure, $styles, $content] = fl_ln_plan();
        $drafts = Ingest::problems(FL_LN_HANDLE, $structure, $styles, $content, null);
        $again = Ingest::problems(FL_LN_HANDLE, ...fl_ln_plan(), fidelity: null);
        $keys = array_column($drafts, 'key');

        expect($keys)->toBe(array_column($again, 'key'))
            ->and(array_unique($keys))->toBe($keys)
            ->and($drafts[0]['key'])->toBe(sha1("contract\0contract.tree\0I93:29;93:7\0"))
            ->and(fl_ig_by($drafts)['translate.grid.align article base']['key'])->toBe(sha1("translate\0translate.grid.align\0article\0base"))
            ->and(Problem::key('fidelity', 'fidelity.box.off', 'title', 'lg'))->not->toBe(Problem::key('fidelity', 'fidelity.box.off', 'title', 'md'));
    });
});

describe('the verify report', function () {
    it('makes a problem of each node box not ok at a breakpoint and each range problem, in breakpoint order, for the importer', function () {
        [$structure, $styles, $content] = fl_ln_fixture();
        $drafts = Ingest::problems(FL_LN_HANDLE, $structure, $styles, $content, fl_ln_fidelity());

        expect(array_map(static fn (array $d): string => "{$d['source']} {$d['code']} {$d['breakpoint']} → {$d['target']}", $drafts))->toBe([
            'fidelity fidelity.box.shown base → importer',
            'fidelity fidelity.box.off lg → importer',
            'fidelity fidelity.box.off lg → importer',
            'fidelity fidelity.box.missing lg → importer',
            'range range.overflow base → importer',
            'range range.escape lg → importer',
        ])
            ->and(array_unique(array_column($drafts, 'severity')))->toBe(['warning']);
    });

    it('makes a problem of each kind of look check that fails on a node at a breakpoint, naming both values', function () {
        [$structure, $styles, $content] = fl_ln_fixture();
        $looks = array_values(array_filter(Ingest::problems(FL_LN_HANDLE, $structure, $styles, $content, fl_ln_fidelity_looks()), static fn (array $d): bool => in_array($d['code'], Ingest::LOOK_CODES, true)));

        expect(array_map(static fn (array $d): string => "{$d['source']} {$d['code']} {$d['cmsNode']} {$d['breakpoint']} → {$d['target']}", $looks))->toBe([
            'fidelity fidelity.color.off title lg → importer',
            'fidelity fidelity.type.off title lg → importer',
            'fidelity fidelity.visibility.off article lg → importer',
        ])
            ->and($looks[0]['message'])->toEndWith(' at lg (1440 px) draws its colour #20211f where Figma has #3154e9.')
            ->and($looks[1]['message'])->toEndWith(' at lg (1440 px) draws its font size 18 where Figma has 16; weight 400 where Figma has 500.')
            ->and($looks[2]['key'])->toBe(Problem::key('fidelity', 'fidelity.visibility.off', 'article#2', 'lg'))
            ->and($looks[2]['figmaNodeId'])->toBe('93:32')
            ->and(array_unique(array_column($looks, 'severity')))->toBe(['warning']);
    });

    it('makes a problem of each element whose keyboard focus ring is not the Brand\'s, and of each ring cut off, at its node and breakpoint', function () {
        [$structure, $styles, $content] = fl_ln_fixture();
        $focus = array_values(array_filter(Ingest::problems(FL_LN_HANDLE, $structure, $styles, $content, fl_ln_fidelity_focus()), static fn (array $d): bool => $d['source'] === 'focus'));

        expect(array_map(static fn (array $d): string => "{$d['code']} {$d['cmsNode']} {$d['breakpoint']} → {$d['target']}", $focus))->toBe([
            'focus.ring.off productDemo base → importer',
            'focus.ring.off article lg → importer',
            'focus.cut article lg → importer',
        ])
            ->and($focus[0]['message'])->toEndWith(' at base (390 px) draws its keyboard focus ring with style none where the Brand has solid.')
            ->and($focus[1]['message'])->toEndWith(' at lg (1440 px) draws its keyboard focus ring with width 1 px where the Brand has 2 px; colour #20211f where the Brand has #0c5fd6.')
            ->and($focus[1]['key'])->toBe(Problem::key('focus', 'focus.ring.off', 'article#2', 'lg'))
            ->and($focus[1]['figmaNodeId'])->toBe('93:32')
            ->and($focus[2]['message'])->toEndWith(' at lg (1440 px) has its keyboard focus ring cut off by 3 px by “Articles”.')
            ->and($focus[2]['key'])->toBe(Problem::key('focus', 'focus.cut', 'article#3', 'lg'))
            ->and(array_unique(array_column($focus, 'severity')))->toBe(['warning']);
    });

    it('says what to do about a ring that is not the Brand\'s: a button\'s in its style preset, another element\'s by importing it again or in the preset editor', function () {
        [$structure, $styles, $content] = fl_ln_fixture();
        $ringFixes = static function (array $structure) use ($styles, $content): array {
            $off = array_filter(Ingest::problems(FL_LN_HANDLE, $structure, $styles, $content, fl_ln_fidelity_focus()), static fn (array $d): bool => $d['code'] === 'focus.ring.off');

            return array_column($off, 'fix', 'cmsNode');
        };
        $asButton = $structure;
        foreach ($asButton['nodes'] as $n => $node) {
            if ($node['id'] === 'productDemo') {
                $asButton['nodes'][$n]['role'] = 'button';
            }
        }

        expect($ringFixes($structure)['article'])->toBe('Import it again: a new import gives each element the Brand\'s ring. Or give it the ring in the preset editor, under Focus › This element.')
            ->and($ringFixes($structure)['productDemo'])->toBe($ringFixes($structure)['article'])
            ->and($ringFixes($asButton)['productDemo'])->toBe('Its ring is its style preset\'s: run php craft fields-library/figma/keyboard-looks, which gives the imported button and link styles the keyboard looks they lack and keeps every edit, or give that style the Brand\'s ring in the preset editor, under Focus › This element.')
            ->and(array_column(array_filter(Ingest::problems(FL_LN_HANDLE, $structure, $styles, $content, fl_ln_fidelity_focus()), static fn (array $d): bool => $d['code'] === 'focus.cut'), 'fix'))->toBe([null]);
    });

    it('says a control over a video whose ring draws the media ring\'s band is off the media ring, not the Brand\'s, and how to give it back', function () {
        [$structure, $styles, $content] = fl_ln_fixture();
        $fidelity = fl_ln_fidelity_focus();
        $fidelity['breakpoints']['lg']['focus']['rings'][1]['against'] = 'media';
        $off = array_values(array_filter(Ingest::problems(FL_LN_HANDLE, $structure, $styles, $content, $fidelity), static fn (array $d): bool => $d['code'] === 'focus.ring.off' && $d['breakpoint'] === 'lg'));

        expect($off[0]['message'])->toEndWith(' at lg (1440 px) draws its keyboard focus ring with width 1 px where the media ring has 2 px; colour #20211f where the media ring has #0c5fd6.')
            ->and($off[0]['fix'])->toBe('Its ring is the media ring of a control over a picture, a black outline with a white band against it: import it again, or give it that ring in the preset editor, under Focus › This element.');
    });

    it('names what cuts a ring off: a node by its name, the screen\'s side, or another box by its tag', function () {
        [$structure, $styles, $content] = fl_ln_fixture();
        $by = static function (string $what) use ($structure, $styles, $content): string {
            $fidelity = fl_ln_fidelity_focus();
            $fidelity['breakpoints']['lg']['focus']['rings'][2]['cut']['by'] = $what;
            $cut = array_values(array_filter(Ingest::problems(FL_LN_HANDLE, $structure, $styles, $content, $fidelity), static fn (array $d): bool => $d['code'] === 'focus.cut'));

            return $cut[0]['message'];
        };

        expect($by('viewport'))->toEndWith(' cut off by 3 px by the screen\'s side.')
            ->and($by('div'))->toEndWith(' cut off by 3 px by a <div> box.');
    });

    it('reads the focus only from a report that measured it, and the rings\' contrast only from one that photographed them', function () {
        $focused = fl_ln_fidelity_focus();
        $unfocused = fl_ln_fidelity_focus();
        unset($unfocused['focus']);

        expect(Ingest::sources(null))->toBe(Line::PLAN_SOURCES)
            ->and(Ingest::sources(fl_ln_fidelity()))->toBe([...Line::PLAN_SOURCES, 'fidelity', 'range'])
            ->and(Ingest::sources($focused))->toBe([...Line::PLAN_SOURCES, 'fidelity', 'range', 'focus'])
            ->and(Ingest::sources($unfocused))->toBe([...Line::PLAN_SOURCES, 'fidelity', 'range'])
            ->and(Ingest::sources(fl_ln_fidelity_contrast()))->toBe([...Line::PLAN_SOURCES, 'fidelity', 'range', 'focus', 'contrast'])
            ->and(Line::VERIFY_SOURCES)->toBe(['fidelity', 'range', 'focus', 'contrast']);
    });

    it('makes a problem of each ring that cannot be seen on what it sits on, with the fix for what that paints', function () {
        [$structure, $styles, $content] = fl_ln_fixture();
        $contrast = array_values(array_filter(Ingest::problems(FL_LN_HANDLE, $structure, $styles, $content, fl_ln_fidelity_contrast()), static fn (array $d): bool => $d['source'] === 'contrast'));

        expect(array_map(static fn (array $d): string => "{$d['code']} {$d['cmsNode']} {$d['breakpoint']} → {$d['target']}", $contrast))->toBe([
            'focus.contrast productDemo base → preset',
            'focus.contrast article lg → preset',
            'focus.contrast article lg → preset',
        ])
            ->and($contrast[0]['message'])->toEndWith(' at base (390 px) draws a keyboard focus ring that cannot be seen on the page: it reads 3:1 along 40 % of its top, 40 % of its bottom, where each side needs 90 %.')
            ->and($contrast[0]['fix'])->toBe('Give it a ring whose colour reads on the page in the preset editor, under Focus › This element.')
            ->and($contrast[1]['message'])->toEndWith(' at lg (1440 px) draws a keyboard focus ring that cannot be seen on “Articles”: it reads 3:1 along 12 % of its top, 100 % of its right, 0 % of its bottom, 100 % of its left, where each side needs 90 %.')
            ->and($contrast[1]['fix'])->toBe('Give “Articles” the Background tone of its fill in the preset editor (Background › Background tone): the ring is that tone\'s ink-accent, which reads on it.')
            ->and($contrast[1]['key'])->toBe(Problem::key('contrast', 'focus.contrast', 'article#2', 'lg'))
            ->and($contrast[1]['figmaNodeId'])->toBe('93:32')
            ->and($contrast[2]['fix'])->toStartWith('It sits on an image, a video or a drawing, where no single colour reads everywhere')
            ->and(array_unique(array_column($contrast, 'severity')))->toBe(['warning']);
    });

    it('names in a contrast problem\'s message the ratio and the share fidelity.js measures by', function () {
        preg_match('/RING_CONTRAST = \{ ratio: ([\d.]+), share: ([\d.]+),/', (string) file_get_contents(dirname(__DIR__, 2) . '/resources/figma/fidelity.js'), $limits);

        expect([Ingest::RING_RATIO, Ingest::RING_SHARE])->toBe([(int) $limits[1], (float) $limits[2]]);
    });

    it('writes what is off, by how much, and where', function () {
        [$structure, $styles, $content] = fl_ln_fixture();
        $drafts = Ingest::problems(FL_LN_HANDLE, $structure, $styles, $content, fl_ln_fidelity());

        expect(array_column($drafts, 'message'))->toBe([
            '“Product demo” renders at base (390 px), where Figma has no layer.',
            '“Title” is 12 px off its Figma box at lg (1440 px) (tolerance 4 px): x 0, y +12, w -3, h 0.',
            '“Article” is 6 px off its Figma box at lg (1440 px) (tolerance 4 px): x +6, y 0, w 0, h 0.',
            '“Paragraph” does not render at lg (1440 px), where Figma has it.',
            "At 360 px (base) the page scrolls sideways by 12.5 px.\nAt 767 px (base) the page scrolls sideways by 3 px.",
            'At 1024 px (lg) “Articles” leaves “Home · Entries” by 344 px.',
        ])
            ->and(array_unique(array_column($drafts, 'fix')))->toBe([null]);
    });

    it('says how far a box moved with what places it, and its offset without that move', function () {
        [$structure, $styles, $content] = fl_ln_fixture();
        $fidelity = fl_ln_fidelity();
        $fidelity['breakpoints'] = ['base' => ['width' => 390, 'nodes' => [
            'articles' => ['figma' => ['x' => 0, 'y' => 200, 'w' => 390, 'h' => 900], 'render' => ['x' => 0, 'y' => 199.8, 'w' => 390, 'h' => 908.39], 'delta' => ['x' => 0, 'y' => -0.2, 'w' => 0, 'h' => 8.39], 'moved' => ['x' => 0, 'y' => -0.2], 'off' => 8.39, 'ok' => false],
        ]]];
        $fidelity['range'] = [];
        $drafts = Ingest::problems(FL_LN_HANDLE, $structure, $styles, $content, $fidelity);

        expect(array_column($drafts, 'message'))->toBe([
            '“Articles” is 8.39 px off its Figma box at base (390 px) (tolerance 4 px), not counting the x 0, y -0.2 it moves with its container or the element before it: x 0, y 0, w 0, h +8.39.',
        ]);
    });

    it('makes a problem of a node that no longer fills its column at a width of its range, placed at its layer', function () {
        [$structure, $styles, $content] = fl_ln_fixture();
        $fidelity = fl_ln_fidelity();
        $fidelity['breakpoints'] = [];
        $fidelity['range'] = [['breakpoint' => 'lg', 'width' => 1920, 'problems' => [['kind' => 'detach', 'node' => 'articles', 'parent' => 'section', 'by' => 400]]]];
        $drafts = Ingest::problems(FL_LN_HANDLE, $structure, $styles, $content, $fidelity);
        $range = array_values(array_filter($drafts, static fn (array $d): bool => $d['source'] === 'range'));

        expect(array_map(static fn (array $d): array => [$d['code'], $d['cmsNode'], $d['breakpoint'], $d['figmaNodeId'], $d['target'], $d['message']], $range))->toBe([
            ['range.detach', 'articles', 'lg', '93:28', 'importer', 'At 1920 px (lg) “Articles” no longer fills the width of “Home · Entries”, as Figma declares: its sides are 400 px off.'],
        ]);
    });

    it('places a list\'s n-th item at that item\'s Figma layer, the node its template\'s', function () {
        [$structure, $styles, $content] = fl_ln_fixture();
        $drafts = Ingest::problems(FL_LN_HANDLE, $structure, $styles, $content, fl_ln_fidelity());
        $default = StableUid::forComponentPreset(FL_LN_HANDLE, 'default');
        $place = static fn (array $d): array => [$d['cmsNode'], $d['breakpoint'], $d['figmaNodeId'], $d['presetUid']];

        expect($place($drafts[0]))->toBe(['productDemo', 'base', '143:138', $default])
            ->and($place($drafts[1]))->toBe(['title', 'lg', 'I93:29;93:3', $default])
            ->and($place($drafts[2]))->toBe(['article', 'lg', '93:32', $default])
            ->and($place($drafts[3]))->toBe(['paragraph', 'lg', '93:35', $default])
            ->and($place($drafts[4]))->toBe([null, 'base', null, null])
            ->and($place($drafts[5]))->toBe(['articles', 'lg', '93:28', $default])
            ->and($drafts[2]['key'])->toBe(Problem::key('fidelity', 'fidelity.box.off', 'article#2', 'lg'))
            ->and($drafts[1]['key'])->not->toBe($drafts[2]['key']);
    });
});

describe('the places', function () {
    it('fall back to the lock for a node the plan lacks, and to the widest version for a breakpoint the node lacks', function () {
        [$structure] = fl_ln_fixture();
        $places = new Places(FL_LN_HANDLE, $structure, ['ghost' => ['base' => '9:1', 'lg' => '9:3']] + fl_ln_lock()['nodes']);

        expect($places->figmaId('ghost', 'md'))->toBe('9:3')
            ->and($places->figmaId('ghost', 'base'))->toBe('9:1')
            ->and($places->figmaId('demoPanel', 'md'))->toBe('179:328')
            ->and($places->figmaId('nobody', 'lg'))->toBeNull()
            ->and($places->figmaId(null, 'lg'))->toBeNull()
            ->and($places->has('ghost'))->toBeTrue()
            ->and($places->has('nobody'))->toBeFalse()
            ->and($places->label('heading'))->toBe('Heading')
            ->and($places->label('ghost'))->toBe('ghost')
            ->and(Places::pick(['md' => '1:2', 'xl' => '1:5', 'lg' => '1:4'], null))->toBe('1:5')
            ->and(Places::pick('1:9', 'lg'))->toBe('1:9')
            ->and(Places::pick([], 'lg'))->toBeNull()
            ->and(Places::defaultPresetUid(FL_LN_HANDLE))->toBe(StableUid::forComponentPreset(FL_LN_HANDLE, 'default'));
    });
});

describe('the workspace', function () {
    it('reads the plan and the verify report, and says when the report is older than the plan', function () {
        $dir = fl_ln_workspace(fl_ln_plan(), fl_ln_fidelity());
        touch("{$dir}/verify/fidelity.json", time() - 60);
        touch("{$dir}/structure.json", time());
        $stale = Ingest::fromWorkspace(new Workspace($dir), FL_LN_HANDLE);
        touch("{$dir}/verify/fidelity.json", time() + 5);
        $fresh = Ingest::fromWorkspace(new Workspace($dir), FL_LN_HANDLE);

        expect($stale['fidelity'])->toBeTrue()
            ->and($stale['stale'])->toBeTrue()
            ->and($fresh['stale'])->toBeFalse()
            ->and($fresh['drafts'])->toHaveCount(14)
            ->and(array_values(array_unique(array_column($fresh['drafts'], 'source'))))->toBe(['contract', 'interpret', 'translate', 'model', 'fidelity', 'range']);
    });

    it('reads no verify report when there is none, and refuses a plan document that is missing or not its schema', function () {
        $dir = fl_ln_workspace(fl_ln_plan(), null);
        $none = Ingest::fromWorkspace(new Workspace($dir), FL_LN_HANDLE);
        file_put_contents("{$dir}/verify-broken.json", '{}');
        mkdir("{$dir}/verify");
        file_put_contents("{$dir}/verify/fidelity.json", json_encode(['schema' => 'figma-verify@1']));

        expect($none['fidelity'])->toBeFalse()
            ->and($none['stale'])->toBeFalse()
            ->and($none['drafts'])->toHaveCount(8)
            ->and(fn () => Ingest::fromWorkspace(new Workspace($dir), FL_LN_HANDLE))->toThrow(InvalidArgumentException::class, 'Expected a figma-fidelity@1 document, found schema "figma-verify@1".')
            ->and(fn () => Ingest::fromWorkspace(new Workspace(fl_fg_temp()), FL_LN_HANDLE))->toThrow(InvalidArgumentException::class);
    });
});

describe('noise deduplication', function () {
    it('suppresses descendant fidelity.box.missing drafts when an ancestor is already missing', function () {
        [$structure, $styles, $content] = fl_ln_fixture();
        $missing = ['figma' => ['x' => 0, 'y' => 0, 'w' => 100, 'h' => 40], 'render' => null, 'delta' => null, 'moved' => null, 'off' => null, 'ok' => false];
        $fidelity = [
            'schema' => Ingest::FIDELITY_SCHEMA,
            'tolerancePx' => 4,
            'breakpoints' => ['lg' => ['width' => 1440, 'nodes' => [
                'articles' => $missing,
                'article' => $missing,
                'title' => $missing,
            ]]],
            'range' => [],
        ];

        $drafts = Ingest::problems(FL_LN_HANDLE, $structure, $styles, $content, $fidelity);
        $missingNodes = array_values(array_map(static fn (array $d): ?string => $d['cmsNode'], array_filter($drafts, static fn (array $d): bool => $d['code'] === Ingest::FIDELITY_MISSING)));

        expect($missingNodes)->toBe(['articles']);
    });

    it('groups identical fidelity.color.off and fidelity.stroke.off drafts across list items', function () {
        [$structure, $styles, $content] = fl_ln_fixture();
        $colorFail = ['ok' => false, 'checks' => [['prop' => 'colour', 'figma' => '#111111', 'render' => '#222222', 'ok' => false]]];
        $strokeFail = ['ok' => false, 'checks' => [['prop' => 'stroke', 'figma' => '1 1 1 1 #000000', 'render' => '1 1 1 1 #333333', 'ok' => false]]];
        $fidelity = [
            'schema' => Ingest::FIDELITY_SCHEMA,
            'tolerancePx' => 4,
            'breakpoints' => ['lg' => ['width' => 1440, 'nodes' => [], 'looks' => ['nodes' => [
                'title' => $colorFail,
                'title#2' => $colorFail,
                'article' => $strokeFail,
                'article#2' => $strokeFail,
            ]]]],
            'range' => [],
        ];

        $drafts = Ingest::problems(FL_LN_HANDLE, $structure, $styles, $content, $fidelity);
        $lookDrafts = array_values(array_filter($drafts, static fn (array $d): bool => in_array($d['code'], ['fidelity.color.off', 'fidelity.stroke.off'], true)));

        expect($lookDrafts)->toHaveCount(2)
            ->and($lookDrafts[0]['message'])->toEndWith(' (2 items)')
            ->and($lookDrafts[1]['message'])->toEndWith(' (2 items)');
    });
});
