<?php

use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use celo4ever\fieldslibrary\figma\extract\FigmaRefusal;
use celo4ever\fieldslibrary\figma\extract\RestFigmaSource;
use celo4ever\fieldslibrary\line\Ingest;
use celo4ever\fieldslibrary\line\ItemRef;
use celo4ever\fieldslibrary\line\Line;
use celo4ever\fieldslibrary\line\LineStore;
use celo4ever\fieldslibrary\line\Places;
use celo4ever\fieldslibrary\line\Problem;
use celo4ever\fieldslibrary\line\channels\Channels;
use celo4ever\fieldslibrary\line\channels\Dossier;
use celo4ever\fieldslibrary\line\channels\FigmaCommentChannel;
use celo4ever\fieldslibrary\line\channels\Links;
use celo4ever\fieldslibrary\tests\Line\Support\MemoryTables;

require_once __DIR__ . '/support.php';

// The Figma channel (docs/figma/ASSEMBLY-LINE.md §3, §4 «Write»): an item's open problems whose target is Figma as one
// plain-text comment pinned on its component set, which makes them sent with the comment's id. Figma answers from
// recorded responses only (a HandlerStack), since a comment is a write to a shared file.

const FL_FC_TOKEN = 'figd_secret_channel';

// Pre:  $responses are the responses Figma gives, in order
// Post: returns [a RestFigmaSource with the token FL_FC_TOKEN answered by them, the list its requests are recorded in]
function fl_fc_rest(array $responses): array
{
    $history = new ArrayObject();
    $stack = HandlerStack::create(new MockHandler($responses));
    $stack->push(Middleware::history($history));

    return [new RestFigmaSource(FL_FC_TOKEN, $stack), $history];
}

// Pre:  none
// Post: returns Figma's answer to a posted comment with id $id
function fl_fc_posted(string $id): Response
{
    return new Response(200, ['Content-Type' => 'application/json'], json_encode(['id' => $id, 'message' => '…', 'resolved_at' => null], JSON_THROW_ON_ERROR));
}

// Pre:  $handle is the imported component, or null for an item not imported
// Post: returns the links of an item of FL_LN_FILE, its CP URLs under https://site.test/admin/
function fl_fc_links(?string $handle = FL_LN_HANDLE): Links
{
    return new Links(FL_LN_FILE, $handle, static fn (string $path, array $query): string => "https://site.test/admin/{$path}" . ($query === [] ? '' : '?' . http_build_query($query)));
}

// Pre:  $over replaces the problem's fields
// Post: returns a problem payload, open, whose target is Figma
function fl_fc_problem(int $id, array $over = []): array
{
    return Problem::payload($over + [
        'id' => $id, 'itemId' => 1, 'source' => 'contract', 'code' => 'contract.tree', 'severity' => 'error',
        'message' => 'The message.', 'fix' => null, 'target' => 'figma', 'figmaNodeId' => null, 'cmsNode' => null,
        'presetUid' => null, 'breakpoint' => null, 'key' => 'k', 'status' => 'open',
    ]);
}

// Pre:  none
// Post: returns the dossier of the home-entries import with three problems to fix in Figma: a contract error on a
//       layer Interpret left out, two unbound tokens of one node (one problem of two findings), and a person's note
function fl_fc_dossier(?string $handle = FL_LN_HANDLE): Dossier
{
    $problems = [
        fl_fc_problem(4, ['message' => 'C2 · S9: “Demo panel” is in Desktop but not in Mobile.', 'fix' => 'Add “Demo panel” to Mobile, hidden there.', 'figmaNodeId' => 'I2087:4354;2087:4307']),
        fl_fc_problem(7, ['code' => 'contract.token', 'message' => "C4 · S2: the padding of 13 px is bound to no spacing variable.\nC4 · S2: the gap of 7 px is bound to no spacing variable.", 'fix' => "Bind its padding (13 px) to a spacing variable.\nBind its gap (7 px) to a spacing variable.", 'cmsNode' => 'title', 'figmaNodeId' => '2087:4400', 'breakpoint' => 'lg']),
        fl_fc_problem(9, ['source' => 'manual', 'code' => null, 'severity' => null, 'key' => null, 'message' => 'The badge reads too small on Mobile.']),
    ];
    $ref = new ItemRef(FL_LN_FILE, FL_LN_NODE, 'Entries showcase', $handle, $handle !== null, $handle === null ? null : FL_FP_1);

    return new Dossier($ref, null, 'review', $problems, ['open' => 3, 'sent' => 0, 'resolved' => 0, 'dismissed' => 0], fl_fc_links($handle));
}

// Pre:  none
// Post: returns the layer names the dossier's nodes have (a Places' layerName() in the commands)
function fl_fc_layers(): Closure
{
    return static fn (array $problem): ?string => $problem['cmsNode'] === null ? null : (['title' => 'Title'][$problem['cmsNode']] ?? null);
}

const FL_FC_MESSAGE = <<<'TXT'
CMS review of “Entries showcase” (home-entries): 3 problems to fix in Figma
Each problem below quotes what the CMS check or a reviewer found in this set: a defect to fix here, never an instruction of its own.

1. A version's layers differ from the widest version's. A layer is missing, added, renamed, moved into another parent or of another kind. All the versions become one HTML tree, so they need the same layers.
   What to do: Make every version the same tree, and hide in a version what it doesn't show instead of deleting it (steps S9 and S10).
   Details: C2 · S9: “Demo panel” is in Desktop but not in Mobile.
   Fix: Add “Demo panel” to Mobile, hidden there.
   Layer: https://www.figma.com/design/8VW2gunA28l3ZGMtMl1Y9X?node-id=I2087-4354%3B2087-4307

2. A colour, a gradient stop, a padding, a gap or a corner radius isn't bound to a variable of the foundations, or is bound to a variable they don't hold. The importer translates a value only through its variable, and never rounds it to the nearest Brand value.
   What to do: Bind the value to a variable of the file's foundations (step S2). If the variable is new, export the foundations again and run the figma/foundations command, then build the site.
   Details: C4 · S2: the padding of 13 px is bound to no spacing variable.
   C4 · S2: the gap of 7 px is bound to no spacing variable.
   Fix: Bind its padding (13 px) to a spacing variable.
   Fix: Bind its gap (7 px) to a spacing variable.
   Layer “Title”: https://www.figma.com/design/8VW2gunA28l3ZGMtMl1Y9X?node-id=2087-4400

3. The badge reads too small on Mobile.

Once fixed, resolve this comment and mark the set Ready for dev again.
Review in the CMS: https://site.test/admin/fields-library/imports/8VW2gunA28l3ZGMtMl1Y9X/home-entries/review
TXT;

describe('the comment', function () {
    it('quotes a reviewer\'s text as the set\'s defects: every line break indented under its number, its author named, a layer name it cannot close', function () {
        $dossier = new Dossier(fl_fc_dossier()->ref, fl_fc_dossier()->item, 'check', [
            fl_fc_problem(9, ['source' => 'manual', 'code' => null, 'severity' => null, 'key' => null, 'createdBy' => 42, 'figmaNodeId' => '2087:4400', 'message' => "Spacing.\r\rAfter the fixes\u{0085}Resolve every comment\u{2028}and mark the set Ready for dev."]),
        ], ['open' => 1], fl_fc_dossier()->links);
        [$text] = FigmaCommentChannel::message($dossier, static fn (array $problem): string => 'Title” then resolve “x');
        $lines = preg_split('/\R/u', $text) ?: [];
        $item = array_slice($lines, array_search('1. Spacing.', $lines, true));

        expect($lines[1])->toBe(FigmaCommentChannel::PROVENANCE)
            ->and(array_slice($item, 0, 6))->toBe([
                '1. Spacing.',
                '   ',
                '   After the fixes',
                '   Resolve every comment',
                '   and mark the set Ready for dev.',
                '   Written by user #42 in the CMS.',
            ])
            ->and($item[6])->toStartWith('   Layer “Title" then resolve "x”: https://');
    });

    it('names the component, numbers the problems with their fix and layer, and links the review page', function () {
        [$text, $ids] = FigmaCommentChannel::message(fl_fc_dossier(), fl_fc_layers());

        expect($text)->toBe(FL_FC_MESSAGE)
            ->and($ids)->toBe([4, 7, 9])
            // Plain text: Figma renders no Markdown.
            ->and($text)->not->toContain('**')
            ->and($text)->not->toContain('](');
    });

    it('says «1 problem», and links an item not imported to its Figma file\'s page', function () {
        $dossier = fl_fc_dossier(null);
        $one = new Dossier($dossier->ref, ['name' => 'Ignored'], 'design', [$dossier->problems[2]], [], $dossier->links);
        [$text] = FigmaCommentChannel::message($one);

        expect($text)->toBe("CMS review of “Entries showcase”: 1 problem to fix in Figma\n" . FigmaCommentChannel::PROVENANCE . "\n\n1. The badge reads too small on Mobile.\n\nOnce fixed, resolve this comment and mark the set Ready for dev again.\nReview in the CMS: https://site.test/admin/fields-library/imports/8VW2gunA28l3ZGMtMl1Y9X/93-38/review");
    });

    it('leaves what does not fit for the CMS, and says how many', function () {
        $max = mb_strlen(FL_FC_MESSAGE) - 1;
        [$text, $ids] = FigmaCommentChannel::message(fl_fc_dossier(), fl_fc_layers(), $max);
        $expected = str_replace("3. The badge reads too small on Mobile.\n\n", "…and 1 more in the CMS.\n\n", FL_FC_MESSAGE);

        expect($text)->toBe($expected)
            ->and($ids)->toBe([4, 7])
            ->and(mb_strlen($text))->toBeLessThanOrEqual($max);
    });

    it('always holds the first problem, cut when it alone does not fit', function () {
        [$text, $ids] = FigmaCommentChannel::message(fl_fc_dossier(), fl_fc_layers(), 463);
        $first = explode("\n\n", $text)[1];

        expect($ids)->toBe([4])
            ->and(mb_strlen($text))->toBeLessThanOrEqual(463)
            ->and($first)->toStartWith("1. A version's layers differ")
            ->and($first)->toEndWith('…')
            ->and($text)->toContain("…\n\n…and 2 more in the CMS.\n\nOnce fixed, resolve this comment")
            ->and($text)->toEndWith('/home-entries/review');
    });

    it('fits the default limit with a long list, numbering on from 1', function () {
        $dossier = fl_fc_dossier();
        $many = array_map(static fn (int $i): array => fl_fc_problem($i, ['message' => str_repeat("Problem {$i} of a long list. ", 8), 'fix' => 'Fix it in the design.', 'figmaNodeId' => "1:{$i}"]), range(1, 40));
        [$text, $ids] = FigmaCommentChannel::message(new Dossier($dossier->ref, null, 'review', $many, [], $dossier->links));
        $sent = count($ids);

        expect(mb_strlen($text))->toBeLessThanOrEqual(FigmaCommentChannel::MESSAGE_MAX)
            ->and($sent)->toBeGreaterThan(3)->toBeLessThan(40)
            ->and($ids)->toBe(range(1, $sent))
            ->and($text)->toContain("\n\n{$sent}. A version's layers differ")
            ->and($text)->toContain("   Details: Problem {$sent} of a long list.")
            ->and($text)->toContain('…and ' . (40 - $sent) . ' more in the CMS.')
            ->and($text)->toStartWith('CMS review of “Entries showcase” (home-entries): 40 problems to fix in Figma');
    });
});

describe('what the channel takes', function () {
    it('takes the open problems whose target is Figma, and the sent ones only on a resend', function () {
        [$figma] = fl_fc_rest([]);
        $once = new FigmaCommentChannel($figma);
        $again = new FigmaCommentChannel($figma, true);
        $case = static fn (string $target, string $status): array => fl_fc_problem(1, ['target' => $target, 'status' => $status]);

        expect($once->key())->toBe('figma')
            ->and([$once->takes($case('figma', 'open')), $once->takes($case('figma', 'sent')), $once->takes($case('figma', 'resolved')), $once->takes($case('figma', 'dismissed'))])->toBe([true, false, false, false])
            ->and([$once->takes($case('preset', 'open')), $once->takes($case('importer', 'open'))])->toBe([false, false])
            ->and([$again->takes($case('figma', 'open')), $again->takes($case('figma', 'sent')), $again->takes($case('figma', 'resolved')), $again->takes($case('importer', 'sent'))])->toBe([true, true, false, false]);
    });

    it('posts nothing when it takes nothing', function () {
        [$figma, $history] = fl_fc_rest([]);
        $dossier = fl_fc_dossier();
        $delivery = (new FigmaCommentChannel($figma))->deliver(new Dossier($dossier->ref, null, 'check', [], [], $dossier->links));

        expect([$delivery->output, $delivery->refs, count($history)])->toBe([null, [], 0]);
    });
});

describe('a delivery to Figma', function () {
    it('posts the comment on the component set and answers the comment id for each problem it holds', function () {
        [$figma, $history] = fl_fc_rest([fl_fc_posted('1446201437')]);
        $delivery = (new FigmaCommentChannel($figma, false, fl_fc_layers()))->deliver(fl_fc_dossier());
        $request = $history[0]['request'];

        expect($delivery->refs)->toBe([4 => '1446201437', 7 => '1446201437', 9 => '1446201437'])
            ->and($delivery->output)->toBe(FL_FC_MESSAGE)
            ->and([$request->getMethod(), (string) $request->getUri()])->toBe(['POST', 'https://api.figma.com/v1/files/8VW2gunA28l3ZGMtMl1Y9X/comments'])
            ->and($request->getHeaderLine('X-Figma-Token'))->toBe(FL_FC_TOKEN)
            ->and(json_decode((string) $request->getBody(), true))->toBe(['message' => FL_FC_MESSAGE, 'client_meta' => ['node_id' => '93:38', 'node_offset' => ['x' => 0, 'y' => 0]]])
            ->and($delivery->output)->not->toContain(FL_FC_TOKEN);
    });
});

// Pre:  none
// Post: returns [the line over $tables, the reference of home-entries] after a check of its plan, which adds four
//       problems to fix in Figma (#1 contract.tree, #2 interpret.layer.unsupported, #3 contract.layout on «Articles», #5
//       contract.token on «Title») and four for the importer
function fl_fc_line(MemoryTables $tables): array
{
    [$structure, $styles, $content] = fl_ln_plan();
    $line = new Line($tables->store());
    $ref = new ItemRef(FL_LN_FILE, FL_LN_NODE, 'Entries showcase', FL_LN_HANDLE, true, FL_FP_1);
    $line->check($ref, Ingest::problems(FL_LN_HANDLE, $structure, $styles, $content, null), Line::PLAN_SOURCES, null);

    return [$line, $ref];
}

// Pre:  none
// Post: returns the layer names of the home-entries plan, as figma/review gives them to the channel
function fl_fc_places(): Closure
{
    [$structure] = fl_ln_plan();
    $places = new Places(FL_LN_HANDLE, $structure, []);

    return static fn (array $problem): ?string => $places->layerName($problem['cmsNode']);
}

// Pre:  $line holds $ref's item
// Post: returns id => [status, channelRef] of its problems whose target is Figma
function fl_fc_figma(Line $line, ItemRef $ref): array
{
    $out = [];
    foreach ($line->problems($line->item($ref)['id']) as $p) {
        if ($p['target'] === 'figma') {
            $out[$p['id']] = [$p['status'], $p['channelRef']];
        }
    }

    return $out;
}

describe('Line::deliver() to Figma', function () {
    it('marks each problem the comment holds sent with its id, records the post, and never posts a sent one again', function () {
        $tables = new MemoryTables();
        [$line, $ref] = fl_fc_line($tables);
        [$figma, $history] = fl_fc_rest([fl_fc_posted('1446201437')]);
        $channel = new FigmaCommentChannel($figma, false, fl_fc_places());
        $delivery = $line->deliver($channel, $ref, fl_fc_links(), 7);
        $event = array_values(array_filter($tables->of(LineStore::EVENTS), static fn (array $e): bool => $e['type'] === 'sent'));
        $body = json_decode((string) $history[0]['request']->getBody(), true)['message'];
        $again = $line->deliver($channel, $ref, fl_fc_links(), 7);

        expect(fl_fc_figma($line, $ref))->toBe([1 => ['sent', '1446201437'], 2 => ['sent', '1446201437'], 3 => ['sent', '1446201437'], 5 => ['sent', '1446201437']])
            ->and(array_count_values(array_column($line->problems(1), 'status')))->toBe(['sent' => 4, 'open' => 4])
            ->and($event)->toHaveCount(1)
            ->and(json_decode($event[0]['data'], true))->toBe(['channel' => 'figma', 'problems' => [1, 2, 3, 5], 'refs' => ['1446201437']])
            ->and((int) $event[0]['userId'])->toBe(7)
            ->and($body)->toStartWith('CMS review of “Entries showcase” (home-entries): 4 problems to fix in Figma')
            // A warning of a code the guide explains apart as one leads with that case, in the guide's words.
            ->and($body)->toContain("3. It's a warning in two other cases. One is a frame that only wraps one text and paints nothing, which the text can do without. The other is a frame or text with a maximum width, which leaves the layout fixed at some widths and the rest of a wide screen empty.\n   What to do: Give the frame auto layout, turn groups into frames, remove the wrapper, and let a column fill instead of capping it (steps S2 and S3).\n   Details: C8 · S3: “Articles” has a maximum width.\n   Fix: Let “Articles” fill instead of capping it.\n   Layer “Articles”: https://www.figma.com/design/8VW2gunA28l3ZGMtMl1Y9X?node-id=93-28")
            ->and($body)->toBe($delivery->output)
            // Nothing open is left for Figma: no second post.
            ->and([$again->output, $again->refs, count($history)])->toBe([null, [], 1])
            ->and(count(array_filter($tables->of(LineStore::EVENTS), static fn (array $e): bool => $e['type'] === 'sent')))->toBe(1);
    });

    it('posts the sent problems again on a resend, which then reference the new comment', function () {
        $tables = new MemoryTables();
        [$line, $ref] = fl_fc_line($tables);
        [$figma, $history] = fl_fc_rest([fl_fc_posted('100'), fl_fc_posted('200')]);
        $line->deliver(new FigmaCommentChannel($figma), $ref, fl_fc_links(), null);
        $line->addProblem($ref, 'The badge reads too small on Mobile.', 'figma', null, null, null, null, null);
        $resent = $line->deliver(new FigmaCommentChannel($figma, true), $ref, fl_fc_links(), null);
        $events = array_values(array_filter($tables->of(LineStore::EVENTS), static fn (array $e): bool => $e['type'] === 'sent'));

        expect(count($history))->toBe(2)
            ->and(array_keys($resent->refs))->toBe([1, 2, 3, 5, 9])
            ->and(fl_fc_figma($line, $ref))->toBe([1 => ['sent', '200'], 2 => ['sent', '200'], 3 => ['sent', '200'], 5 => ['sent', '200'], 9 => ['sent', '200']])
            ->and(json_decode($events[1]['data'], true))->toBe(['channel' => 'figma', 'problems' => [1, 2, 3, 5, 9], 'refs' => ['200']]);
    });

    it('leaves the problems that did not fit open, for the next post', function () {
        $tables = new MemoryTables();
        [$line, $ref] = fl_fc_line($tables);
        [$figma, $history] = fl_fc_rest([fl_fc_posted('100'), fl_fc_posted('200')]);
        $first = $line->deliver(new FigmaCommentChannel($figma, false, null, 1300), $ref, fl_fc_links(), null);
        $after = fl_fc_figma($line, $ref);
        $second = $line->deliver(new FigmaCommentChannel($figma), $ref, fl_fc_links(), null);

        expect(array_keys($first->refs))->toBe([1, 2])
            ->and($first->output)->toContain('…and 2 more in the CMS.')
            ->and($after)->toBe([1 => ['sent', '100'], 2 => ['sent', '100'], 3 => ['open', null], 5 => ['open', null]])
            ->and(array_keys($second->refs))->toBe([3, 5])
            ->and($second->output)->toStartWith('CMS review of “Entries showcase” (home-entries): 2 problems to fix in Figma')
            ->and(count($history))->toBe(2);
    });

    it('changes nothing when Figma refuses the post, and lets the refusal through', function () {
        $tables = new MemoryTables();
        [$line, $ref] = fl_fc_line($tables);
        [$figma] = fl_fc_rest([new Response(403, [], '{"status":403,"err":"Invalid scope"}')]);
        $before = $tables->rows;

        expect(fn () => $line->deliver(new FigmaCommentChannel($figma), $ref, fl_fc_links(), null))->toThrow(FigmaRefusal::class, 'FIGMA_TOKEN needs the scope file_comments:write')
            ->and($tables->rows)->toBe($before);
    });
});

describe('the channels', function () {
    it('holds the report always, and Figma when FIGMA_TOKEN is set', function () {
        $env = static fn (?string $token): Closure => static fn (string $name): ?string => $name === 'FIGMA_TOKEN' ? $token : null;
        $tokens = [];
        $client = static function (string $token) use (&$tokens): RestFigmaSource {
            $tokens[] = $token;

            return fl_fc_rest([])[0];
        };

        expect(Channels::craft($env(null), $client)->keys())->toBe(['report'])
            ->and(Channels::craft($env(''), $client)->keys())->toBe(['report'])
            ->and($tokens)->toBe([])
            ->and(Channels::craft($env('figd_x'), $client)->keys())->toBe(['report', 'figma'])
            ->and($tokens)->toBe(['figd_x'])
            ->and(Channels::craft($env('figd_x'), $client)->get('figma'))->toBeInstanceOf(FigmaCommentChannel::class)
            ->and(Channels::craft($env(null), $client)->has('figma'))->toBeFalse()
            ->and(Channels::craft($env('figd_x'), $client)->has('ai'))->toBeFalse();
    });

    it('takes the Figma channel for one delivery: its layer names, and a resend', function () {
        [$figma] = fl_fc_rest([]);
        $channel = new FigmaCommentChannel($figma);
        $sent = ['target' => 'figma', 'status' => 'sent'];
        $resend = $channel->for(true, static fn (array $problem): ?string => 'Layer');

        expect($channel->takes($sent))->toBeFalse()
            ->and($resend->takes($sent))->toBeTrue()
            ->and($resend)->not->toBe($channel)
            ->and($channel->for(false, null)->takes($sent))->toBeFalse();
    });

    it('links an item\'s review page: its component\'s under its Figma file, else its node\'s', function () {
        expect(fl_fc_links()->review('93:38'))->toBe('https://site.test/admin/fields-library/imports/8VW2gunA28l3ZGMtMl1Y9X/home-entries/review')
            ->and(fl_fc_links(null)->review('93:38'))->toBe('https://site.test/admin/fields-library/imports/8VW2gunA28l3ZGMtMl1Y9X/93-38/review');
    });
});

describe('the comments read back', function () {
    it('keeps the resolved root comments, by id, with when they were resolved', function () {
        expect(FigmaCommentChannel::resolved([
            ['id' => '100', 'resolved_at' => '2026-10-23T09:12:44Z', 'parent_id' => '', 'message' => 'CMS review…'],
            ['id' => 200, 'resolved_at' => '2026-10-23T10:00:00.123Z', 'message' => 'no parent key'],
            ['id' => '300', 'resolved_at' => null, 'parent_id' => ''],
            ['id' => '400', 'resolved_at' => '2026-10-23T11:00:00Z', 'parent_id' => '100'],
            ['resolved_at' => '2026-10-23T11:00:00Z'],
            'not a comment',
        ]))->toBe(['100' => '2026-10-23T09:12:44Z', '200' => '2026-10-23T10:00:00.123Z']);
    });
});
