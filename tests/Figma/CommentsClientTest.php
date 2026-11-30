<?php

use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use celo4ever\fieldslibrary\figma\extract\FigmaRefusal;
use celo4ever\fieldslibrary\figma\extract\RestFigmaSource;

// The Figma client's comment calls (docs/figma/ASSEMBLY-LINE.md §4 «Write»): a root comment posted pinned on a node,
// and a file's comments read back, against recorded responses only, since a comment is a write to a shared file.

const FL_CC_TOKEN = 'figd_secret_comments';

// Pre:  $responses are the responses Figma gives, in order
// Post: returns [a RestFigmaSource with the token FL_CC_TOKEN answered by them, the list its requests are recorded in]
function fl_cc_rest(array $responses): array
{
    $history = new ArrayObject();
    $stack = HandlerStack::create(new MockHandler($responses));
    $stack->push(Middleware::history($history));

    return [new RestFigmaSource(FL_CC_TOKEN, $stack), $history];
}

// Pre:  $call throws
// Post: returns what it threw
function fl_cc_thrown(Closure $call): Throwable
{
    try {
        $call();
    } catch (Throwable $e) {
        return $e;
    }

    throw new RuntimeException('The call threw nothing.');
}

describe('a comment posted on a node', function () {
    it('is a JSON POST to the file\'s comments, pinned on the node at its corner, the token a header', function () {
        [$figma, $history] = fl_cc_rest([new Response(200, ['Content-Type' => 'application/json'], '{"id":"1446201437","message":"x","client_meta":{"node_id":"2087:4348","node_offset":{"x":0,"y":0}}}')]);
        $id = $figma->postComment('aBO6tKTGKPyZFnKAWRG9Vn', '2087:4348', "CMS review: “03 / Services”\n\n1. The gap is bound to no variable.");
        $request = $history[0]['request'];

        expect($id)->toBe('1446201437')
            ->and($request->getMethod())->toBe('POST')
            ->and((string) $request->getUri())->toBe('https://api.figma.com/v1/files/aBO6tKTGKPyZFnKAWRG9Vn/comments')
            ->and($request->getHeaderLine('X-Figma-Token'))->toBe(FL_CC_TOKEN)
            ->and($request->getHeaderLine('Content-Type'))->toBe('application/json')
            ->and(json_decode((string) $request->getBody(), true))->toBe([
                'message' => "CMS review: “03 / Services”\n\n1. The gap is bound to no variable.",
                'client_meta' => ['node_id' => '2087:4348', 'node_offset' => ['x' => 0, 'y' => 0]],
            ])
            ->and(count($history))->toBe(1);
    });

    it('gives a numeric id as a string, and refuses an answer without one', function () {
        [$figma] = fl_cc_rest([new Response(200, [], '{"id":987}'), new Response(200, [], '{"message":"x"}')]);

        expect($figma->postComment('K', '1:2', 'x'))->toBe('987')
            ->and(fn () => $figma->postComment('K', '1:2', 'x'))->toThrow(RuntimeException::class, 'Figma answered the comment on the file K without its id.');
    });

    it('names the scope file_comments:write and the token\'s 90 days on a 403, and never the token', function () {
        [$figma] = fl_cc_rest([new Response(403, [], '{"status":403,"err":"Invalid scope"}')]);
        $refusal = fl_cc_thrown(fn () => $figma->postComment('aBO6tKTGKPyZFnKAWRG9Vn', '2087:4348', 'x'));

        expect($refusal)->toBeInstanceOf(FigmaRefusal::class)
            ->and([$refusal->status, $refusal->scope, $refusal->retryAfter, $refusal->forbidden(), $refusal->rateLimited()])->toBe([403, 'file_comments:write', null, true, false])
            ->and($refusal->getMessage())->toBe("Figma refused the file aBO6tKTGKPyZFnKAWRG9Vn (403: Invalid scope): FIGMA_TOKEN needs the scope file_comments:write and an account that can open the file. A personal access token's scopes are set when it is created, and it lasts 90 days at most: create a new one with the scope if it lacks it or expired.")
            ->and($refusal->getMessage())->not->toContain(FL_CC_TOKEN);
    });

    it('carries a 429\'s Retry-After and says how long to wait', function () {
        [$figma] = fl_cc_rest([new Response(429, ['Retry-After' => '37'], '{"status":429,"err":"Rate limit exceeded"}'), new Response(429, [], '')]);
        $timed = fl_cc_thrown(fn () => $figma->postComment('K', '1:2', 'x'));
        $plain = fl_cc_thrown(fn () => $figma->postComment('K', '1:2', 'x'));

        expect([$timed->status, $timed->retryAfter, $timed->rateLimited(), $timed->forbidden()])->toBe([429, 37, true, false])
            ->and($timed->getMessage())->toBe("Figma's rate limit stopped the request on the file K (429: Rate limit exceeded): wait 37 seconds (Retry-After) and run it again.")
            ->and($plain->retryAfter)->toBeNull()
            ->and($plain->getMessage())->toBe("Figma's rate limit stopped the request on the file K (429): wait a minute and run it again.");
    });

    it('reads a Retry-After of seconds or of a date', function () {
        expect(RestFigmaSource::retryAfter('120'))->toBe(120)
            ->and(RestFigmaSource::retryAfter(' 5 '))->toBe(5)
            ->and(RestFigmaSource::retryAfter(''))->toBeNull()
            ->and(RestFigmaSource::retryAfter('soon'))->toBeNull()
            ->and(RestFigmaSource::retryAfter('Wed, 21 Oct 2015 07:28:00 GMT'))->toBe(0)
            ->and(RestFigmaSource::retryAfter(gmdate('D, d M Y H:i:s', time() + 90) . ' GMT'))->toBeGreaterThan(80)->toBeLessThanOrEqual(90);
    });
});

describe('a file\'s comments', function () {
    it('reads them with a GET of the file\'s comments, listed as Figma gives them', function () {
        $comments = [
            ['id' => '1', 'message' => 'Root', 'client_meta' => ['node_id' => '2087:4348', 'node_offset' => ['x' => 0, 'y' => 0]], 'resolved_at' => '2026-10-23T09:12:44Z', 'parent_id' => '', 'user' => ['handle' => 'Anna'], 'created_at' => '2026-10-22T18:00:00Z'],
            ['id' => '2', 'message' => 'Reply', 'client_meta' => null, 'resolved_at' => null, 'parent_id' => '1', 'user' => ['handle' => 'Alex'], 'created_at' => '2026-10-22T19:00:00Z'],
        ];
        [$figma, $history] = fl_cc_rest([new Response(200, [], json_encode(['comments' => $comments], JSON_THROW_ON_ERROR))]);

        expect($figma->comments('aBO6tKTGKPyZFnKAWRG9Vn'))->toBe($comments)
            ->and($history[0]['request']->getMethod())->toBe('GET')
            ->and((string) $history[0]['request']->getUri())->toBe('https://api.figma.com/v1/files/aBO6tKTGKPyZFnKAWRG9Vn/comments')
            ->and($history[0]['request']->getHeaderLine('X-Figma-Token'))->toBe(FL_CC_TOKEN);
    });

    it('names the scope file_comments:read on a 403, and refuses an answer without their list', function () {
        [$figma] = fl_cc_rest([new Response(403, [], ''), new Response(200, [], '{"comments":{"a":1}}')]);
        $refusal = fl_cc_thrown(fn () => $figma->comments('K'));

        expect([$refusal::class, $refusal->status, $refusal->scope])->toBe([FigmaRefusal::class, 403, 'file_comments:read'])
            ->and($refusal->getMessage())->toStartWith('Figma refused the file K (403): FIGMA_TOKEN needs the scope file_comments:read')
            ->and(fn () => $figma->comments('K'))->toThrow(RuntimeException::class, 'Figma answered the comments of the file K without their list.');
    });

    it('is refused as the content reads are, each call naming its own scope', function () {
        [$figma] = fl_cc_rest([new Response(403, [], '')]);
        $refusal = fl_cc_thrown(fn () => $figma->file('K', 3));

        expect([$refusal::class, $refusal->scope])->toBe([FigmaRefusal::class, 'file_content:read']);
    });
});
