<?php

use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use celo4ever\fieldslibrary\figma\extract\FigmaRefusal;
use celo4ever\fieldslibrary\figma\extract\RestFigmaSource;

// The Figma client's webhook calls (docs/figma/ASSEMBLY-LINE.md §13), on the v2 API: a file's webhooks listed, one
// created, changed and deleted, and its deliveries read, against recorded responses only, since a webhook is a write
// to the account.

const FL_WHC_TOKEN = 'figd_secret_webhooks';

// Pre:  $responses are the responses Figma gives, in order
// Post: returns [a RestFigmaSource with the token FL_WHC_TOKEN answered by them, the list its requests are recorded in]
function fl_whc_rest(array $responses): array
{
    $history = new ArrayObject();
    $stack = HandlerStack::create(new MockHandler($responses));
    $stack->push(Middleware::history($history));

    return [new RestFigmaSource(FL_WHC_TOKEN, $stack), $history];
}

describe('the webhook calls', function () {
    it('lists a file\'s webhooks by a GET of its file context', function () {
        [$figma, $history] = fl_whc_rest([new Response(200, [], '{"webhooks":[{"id":"w1","event_type":"FILE_UPDATE","status":"ACTIVE","endpoint":"https://a.test/x","description":"Fields Library import line"}],"pagination":{}}')]);
        $webhooks = $figma->webhooks('K');
        $request = $history[0]['request'];

        expect($webhooks)->toBe([['id' => 'w1', 'event_type' => 'FILE_UPDATE', 'status' => 'ACTIVE', 'endpoint' => 'https://a.test/x', 'description' => 'Fields Library import line']])
            ->and($request->getMethod())->toBe('GET')
            ->and((string) $request->getUri())->toBe('https://api.figma.com/v2/webhooks?context=file&context_id=K')
            ->and($request->getHeaderLine('X-Figma-Token'))->toBe(FL_WHC_TOKEN);
    });

    it('refuses a list answered without the list', function () {
        [$figma] = fl_whc_rest([new Response(200, [], '{"status":200}')]);

        expect(fn () => $figma->webhooks('K'))->toThrow(RuntimeException::class, 'Figma answered the webhooks of the file K without their list.');
    });

    it('creates an active one on the file by a JSON POST, and gives it as Figma keeps it', function () {
        [$figma, $history] = fl_whc_rest([new Response(200, [], '{"id":"w2","event_type":"DEV_MODE_STATUS_UPDATE","status":"ACTIVE"}')]);
        $webhook = $figma->createWebhook('K', 'DEV_MODE_STATUS_UPDATE', 'https://a.test/x', 'p', 'Fields Library import line');
        $request = $history[0]['request'];

        expect($webhook['id'])->toBe('w2')
            ->and($request->getMethod())->toBe('POST')
            ->and((string) $request->getUri())->toBe('https://api.figma.com/v2/webhooks')
            ->and(json_decode((string) $request->getBody(), true))->toBe(['event_type' => 'DEV_MODE_STATUS_UPDATE', 'context' => 'file', 'context_id' => 'K', 'endpoint' => 'https://a.test/x', 'passcode' => 'p', 'status' => 'ACTIVE', 'description' => 'Fields Library import line']);
    });

    it('changes one by a JSON PUT of its id', function () {
        [$figma, $history] = fl_whc_rest([new Response(200, [], '{"id":"w2","status":"PAUSED"}')]);
        $figma->updateWebhook('K', 'w2', ['status' => 'PAUSED']);
        $request = $history[0]['request'];

        expect($request->getMethod())->toBe('PUT')
            ->and((string) $request->getUri())->toBe('https://api.figma.com/v2/webhooks/w2')
            ->and(json_decode((string) $request->getBody(), true))->toBe(['status' => 'PAUSED']);
    });

    it('deletes one by a DELETE of its id', function () {
        [$figma, $history] = fl_whc_rest([new Response(200, [], '{"id":"w2"}')]);
        $figma->deleteWebhook('K', 'w2');
        $request = $history[0]['request'];

        expect($request->getMethod())->toBe('DELETE')
            ->and((string) $request->getUri())->toBe('https://api.figma.com/v2/webhooks/w2');
    });

    it('reads what Figma sent one in the last week', function () {
        [$figma, $history] = fl_whc_rest([new Response(200, [], '{"requests":[{"webhook_id":"w2","request_info":{"id":"r1","endpoint":"https://a.test/x","payload":{"event_type":"PING"},"sent_at":"2026-10-26T20:00:00Z"},"response_info":{"status":"200","received_at":"2026-10-26T20:00:01Z"},"error_msg":null}]}')]);
        $requests = $figma->webhookRequests('K', 'w2');

        expect($requests[0]['request_info']['payload']['event_type'])->toBe('PING')
            ->and((string) $history[0]['request']->getUri())->toBe('https://api.figma.com/v2/webhooks/w2/requests');
    });

    it('names the scope the call needs on a 403, and never the token', function () {
        [$figma] = fl_whc_rest([new Response(403, [], '{"status":403,"err":"Invalid scope"}'), new Response(403, [], '{"status":403,"err":"Invalid scope"}')]);
        $read = null;
        $write = null;
        try {
            $figma->webhooks('K');
        } catch (FigmaRefusal $e) {
            $read = $e;
        }
        try {
            $figma->createWebhook('K', 'FILE_UPDATE', 'https://a.test/x', 'p', 'd');
        } catch (FigmaRefusal $e) {
            $write = $e;
        }

        expect([$read?->status, $read?->scope])->toBe([403, 'webhooks:read'])
            ->and([$write?->status, $write?->scope])->toBe([403, 'webhooks:write'])
            ->and($write?->getMessage())->toContain('FIGMA_TOKEN needs the scope webhooks:write')
            ->and($write?->getMessage())->not->toContain(FL_WHC_TOKEN);
    });
});
