<?php

use celo4ever\fieldslibrary\figma\toolkit\Workspace;
use celo4ever\fieldslibrary\helpers\StableUid;
use celo4ever\fieldslibrary\line\Ingest;
use celo4ever\fieldslibrary\line\Places;
use celo4ever\fieldslibrary\line\Problem;

require_once __DIR__ . '/support.php';

// The automatic problems of an import (docs/figma/ASSEMBLY-LINE.md §2): the warnings and errors of the plan's three
// documents and the verify report's node boxes and range problems, each with its source, default target, place and
// stable key, over the real plan of the installed ilumnia-services import.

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
            'contract' => 'figma', 'interpret' => 'figma', 'translate' => 'importer', 'model' => 'importer', 'fidelity' => 'importer', 'range' => 'importer',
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
        foreach (glob(fl_fg_fixture('ilumnia-*'), GLOB_ONLYDIR) ?: [] as $dir) {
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

        expect($place($by['contract.tree I2087:4354;2087:4307 -']))->toBe([null, null, 'I2087:4354;2087:4307', null])
            ->and($place($by['interpret.layer.unsupported I220:4229;220:4999 -']))->toBe([null, null, 'I220:4229;220:4999', null])
            ->and($place($by['contract.layout cards -']))->toBe(['cards', null, '2041:4088', $default])
            // A breakpoint picks the node's layer of that version; none, its widest version's.
            ->and($place($by['translate.grid.align cardService md']))->toBe(['cardService', 'md', '2129:8080', $default])
            ->and($place($by['contract.token title -']))->toBe(['title', null, '79:9108', $default])
            // A style variant's issue is seen in that variant's preset.
            ->and($place($by['translate.text.fills title2 lg']))->toBe(['title2', 'lg', 'I220:4229;220:4174', StableUid::forComponentPreset(FL_LN_HANDLE, 'dark')])
            ->and($place($by['translate.preset.extra 220:9999 -']))->toBe([null, null, '220:9999', StableUid::forComponentPreset(FL_LN_HANDLE, 'dark')])
            ->and($place($by['model.list.empty cardService -']))->toBe(['cardService', null, '220:4229', $default]);
    });

    it('keeps the importer\'s text: the message, and a contract issue\'s fix', function () {
        [$structure, $styles, $content] = fl_ln_plan();
        $by = fl_ig_by(Ingest::problems(FL_LN_HANDLE, $structure, $styles, $content, null));

        expect($by['contract.layout cards -']['message'])->toBe('C8 · S3: “Cards” has a maximum width.')
            ->and($by['contract.layout cards -']['fix'])->toBe('Let “Cards” fill instead of capping it.')
            ->and($by['contract.layout cards -']['severity'])->toBe('warning')
            ->and($by['translate.grid.align cardService md']['fix'])->toBeNull();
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
            ->and($drafts[0]['key'])->toBe(sha1("contract\0contract.tree\0I2087:4354;2087:4307\0"))
            ->and(fl_ig_by($drafts)['translate.grid.align cardService md']['key'])->toBe(sha1("translate\0translate.grid.align\0cardService\0md"))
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
            'fidelity fidelity.visibility.off cardService lg → importer',
        ])
            ->and($looks[0]['message'])->toEndWith(' at lg (1440 px) draws its colour #20211f where Figma has #3154e9.')
            ->and($looks[1]['message'])->toEndWith(' at lg (1440 px) draws its font size 18 where Figma has 16; weight 400 where Figma has 500.')
            ->and($looks[2]['key'])->toBe(Problem::key('fidelity', 'fidelity.visibility.off', 'cardService#2', 'lg'))
            ->and($looks[2]['figmaNodeId'])->toBe('220:4240')
            ->and(array_unique(array_column($looks, 'severity')))->toBe(['warning']);
    });

    it('writes what is off, by how much, and where', function () {
        [$structure, $styles, $content] = fl_ln_fixture();
        $drafts = Ingest::problems(FL_LN_HANDLE, $structure, $styles, $content, fl_ln_fidelity());

        expect(array_column($drafts, 'message'))->toBe([
            '“Overlay” renders at base (390 px), where Figma has no layer.',
            '“Title” is 12 px off its Figma box at lg (1440 px) (tolerance 4 px): x 0, y +12, w -3, h 0.',
            '“Card Service” is 6 px off its Figma box at lg (1440 px) (tolerance 4 px): x +6, y 0, w 0, h 0.',
            '“Description” does not render at lg (1440 px), where Figma has it.',
            "At 360 px (base) the page scrolls sideways by 12.5 px.\nAt 767 px (base) the page scrolls sideways by 3 px.",
            'At 1024 px (lg) “Cards” leaves “Ilumnia · Services” by 344 px.',
        ])
            ->and(array_unique(array_column($drafts, 'fix')))->toBe([null]);
    });

    it('says how far a box moved with what places it, and its offset without that move', function () {
        [$structure, $styles, $content] = fl_ln_fixture();
        $fidelity = fl_ln_fidelity();
        $fidelity['breakpoints'] = ['base' => ['width' => 390, 'nodes' => [
            'cards' => ['figma' => ['x' => 0, 'y' => 200, 'w' => 390, 'h' => 900], 'render' => ['x' => 0, 'y' => 199.8, 'w' => 390, 'h' => 908.39], 'delta' => ['x' => 0, 'y' => -0.2, 'w' => 0, 'h' => 8.39], 'moved' => ['x' => 0, 'y' => -0.2], 'off' => 8.39, 'ok' => false],
        ]]];
        $fidelity['range'] = [];
        $drafts = Ingest::problems(FL_LN_HANDLE, $structure, $styles, $content, $fidelity);

        expect(array_column($drafts, 'message'))->toBe([
            '“Cards” is 8.39 px off its Figma box at base (390 px) (tolerance 4 px), not counting the x 0, y -0.2 it moves with its container or the element before it: x 0, y 0, w 0, h +8.39.',
        ]);
    });

    it('makes a problem of a node that no longer fills its column at a width of its range, placed at its layer', function () {
        [$structure, $styles, $content] = fl_ln_fixture();
        $fidelity = fl_ln_fidelity();
        $fidelity['breakpoints'] = [];
        $fidelity['range'] = [['breakpoint' => 'lg', 'width' => 1920, 'problems' => [['kind' => 'detach', 'node' => 'cards', 'parent' => 'section', 'by' => 400]]]];
        $drafts = Ingest::problems(FL_LN_HANDLE, $structure, $styles, $content, $fidelity);
        $range = array_values(array_filter($drafts, static fn (array $d): bool => $d['source'] === 'range'));

        expect(array_map(static fn (array $d): array => [$d['code'], $d['cmsNode'], $d['breakpoint'], $d['figmaNodeId'], $d['target'], $d['message']], $range))->toBe([
            ['range.detach', 'cards', 'lg', '2041:4088', 'importer', 'At 1920 px (lg) “Cards” no longer fills the width of “Ilumnia · Services”, as Figma declares: its sides are 400 px off.'],
        ]);
    });

    it('places a list\'s n-th item at that item\'s Figma layer, the node its template\'s', function () {
        [$structure, $styles, $content] = fl_ln_fixture();
        $drafts = Ingest::problems(FL_LN_HANDLE, $structure, $styles, $content, fl_ln_fidelity());
        $default = StableUid::forComponentPreset(FL_LN_HANDLE, 'default');
        $place = static fn (array $d): array => [$d['cmsNode'], $d['breakpoint'], $d['figmaNodeId'], $d['presetUid']];

        expect($place($drafts[0]))->toBe(['overlay', 'base', 'I220:4229;220:4172', $default])
            ->and($place($drafts[1]))->toBe(['title', 'lg', '79:9108', $default])
            ->and($place($drafts[2]))->toBe(['cardService', 'lg', '220:4240', $default])
            ->and($place($drafts[3]))->toBe(['description', 'lg', '220:4251', $default])
            ->and($place($drafts[4]))->toBe([null, 'base', null, null])
            ->and($place($drafts[5]))->toBe(['cards', 'lg', '2041:4088', $default])
            ->and($drafts[2]['key'])->toBe(Problem::key('fidelity', 'fidelity.box.off', 'cardService#2', 'lg'))
            ->and($drafts[1]['key'])->not->toBe($drafts[2]['key']);
    });
});

describe('the places', function () {
    it('fall back to the lock for a node the plan lacks, and to the widest version for a breakpoint the node lacks', function () {
        [$structure] = fl_ln_fixture();
        $places = new Places(FL_LN_HANDLE, $structure, ['ghost' => ['base' => '9:1', 'lg' => '9:3']] + fl_ln_lock()['nodes']);

        expect($places->figmaId('ghost', 'md'))->toBe('9:3')
            ->and($places->figmaId('ghost', 'base'))->toBe('9:1')
            ->and($places->figmaId('background', 'base'))->toBe('I220:4229;220:4171')
            ->and($places->figmaId('nobody', 'lg'))->toBeNull()
            ->and($places->figmaId(null, 'lg'))->toBeNull()
            ->and($places->has('ghost'))->toBeTrue()
            ->and($places->has('nobody'))->toBeFalse()
            ->and($places->label('title2'))->toBe('Title')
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
