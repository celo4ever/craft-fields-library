<?php

use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use celo4ever\fieldslibrary\figma\extract\FigmaRefusal;
use celo4ever\fieldslibrary\figma\extract\RestFigmaSource;

// The Figma client's Dev resource calls (docs/figma/ASSEMBLY-LINE.md §4): a node's links listed, one posted and one
// deleted, against recorded responses only, since a Dev resource is a write to a shared file.

const FL_DRC_TOKEN = 'figd_secret_dev_resources';

// Pre:  $responses are the responses Figma gives, in order
// Post: returns [a RestFigmaSource with the token FL_DRC_TOKEN answered by them, the list its requests are recorded in]
function fl_drc_rest(array $responses): array
{
    $history = new ArrayObject();
    $stack = HandlerStack::create(new MockHandler($responses));
    $stack->push(Middleware::history($history));

    return [new RestFigmaSource(FL_DRC_TOKEN, $stack), $history];
}

describe('the Dev resource calls', function () {
    it('lists a node\'s Dev resources by a GET of the file\'s, for that node', function () {
        [$figma, $history] = fl_drc_rest([new Response(200, [], '{"dev_resources":[{"id":"d1","name":"Fields Library review","url":"https://craft.test/r","file_key":"K","node_id":"1:2"}]}')]);
        $resources = $figma->devResources('K', '1:2');
        $request = $history[0]['request'];

        expect($resources)->toBe([['id' => 'd1', 'name' => 'Fields Library review', 'url' => 'https://craft.test/r', 'file_key' => 'K', 'node_id' => '1:2']])
            ->and($request->getMethod())->toBe('GET')
            ->and((string) $request->getUri())->toBe('https://api.figma.com/v1/files/K/dev_resources?node_ids=1%3A2')
            ->and($request->getHeaderLine('X-Figma-Token'))->toBe(FL_DRC_TOKEN);
    });

    it('refuses a list answered without the list', function () {
        [$figma] = fl_drc_rest([new Response(200, [], '{"status":200}')]);

        expect(fn () => $figma->devResources('K', '1:2'))->toThrow(RuntimeException::class, 'Figma answered the Dev resources of the file K without their list.');
    });

    it('posts one as a JSON POST naming the file and the node, and gives the id Figma created', function () {
        [$figma, $history] = fl_drc_rest([new Response(200, [], '{"links_created":[{"id":"d2","name":"Fields Library review","url":"https://craft.test/r","file_key":"K","node_id":"1:2"}],"errors":[]}')]);
        $id = $figma->postDevResource('K', '1:2', 'Fields Library review', 'https://craft.test/r');
        $request = $history[0]['request'];

        expect($id)->toBe('d2')
            ->and($request->getMethod())->toBe('POST')
            ->and((string) $request->getUri())->toBe('https://api.figma.com/v1/dev_resources')
            ->and(json_decode((string) $request->getBody(), true))->toBe(['dev_resources' => [['name' => 'Fields Library review', 'url' => 'https://craft.test/r', 'file_key' => 'K', 'node_id' => '1:2']]]);
    });

    it('says why Figma created none, from its errors', function () {
        [$figma] = fl_drc_rest([
            new Response(200, [], '{"links_created":[],"errors":[{"file_key":"K","node_id":"1:2","error":"Node already has the maximum of 10 dev resources"}]}'),
            new Response(200, [], '{"links_created":[]}'),
        ]);

        expect(fn () => $figma->postDevResource('K', '1:2', 'n', 'https://craft.test/r'))->toThrow(RuntimeException::class, 'Figma did not link the node 1:2 of the file K: Node already has the maximum of 10 dev resources.')
            ->and(fn () => $figma->postDevResource('K', '1:2', 'n', 'https://craft.test/r'))->toThrow(RuntimeException::class, 'Figma did not link the node 1:2 of the file K.');
    });

    it('deletes one by a DELETE of its id, whose answer has no body', function () {
        [$figma, $history] = fl_drc_rest([new Response(200)]);
        $figma->deleteDevResource('K', 'd2');
        $request = $history[0]['request'];

        expect($request->getMethod())->toBe('DELETE')
            ->and((string) $request->getUri())->toBe('https://api.figma.com/v1/files/K/dev_resources/d2');
    });

    it('names the scope the call needs on a 403, and never the token', function () {
        [$figma] = fl_drc_rest([new Response(403, [], '{"status":403,"err":"Invalid scope"}'), new Response(403, [], '{"status":403,"err":"Invalid scope"}')]);
        $read = null;
        $write = null;
        try {
            $figma->devResources('K', '1:2');
        } catch (FigmaRefusal $e) {
            $read = $e;
        }
        try {
            $figma->deleteDevResource('K', 'd2');
        } catch (FigmaRefusal $e) {
            $write = $e;
        }

        expect([$read?->status, $read?->scope])->toBe([403, 'file_dev_resources:read'])
            ->and([$write?->status, $write?->scope])->toBe([403, 'file_dev_resources:write'])
            ->and($write?->getMessage())->toContain('FIGMA_TOKEN needs the scope file_dev_resources:write')
            ->and($write?->getMessage())->not->toContain(FL_DRC_TOKEN);
    });
});
