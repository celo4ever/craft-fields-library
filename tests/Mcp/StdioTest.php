<?php

use celo4ever\fieldslibrary\mcp\McpServer;
use celo4ever\fieldslibrary\mcp\Stdio;

require_once __DIR__ . '/support.php';

// The CMS connector's transport (docs/figma/ASSEMBLY-LINE.md §12): MCP over the standard streams, one JSON-RPC message
// per line each way, as Claude Code speaks to a server it starts.

// Pre:  $lines are the input's lines
// Post: returns [the output's lines, the clients the server was made for] after serving $lines
function fl_io_serve(array $lines): array
{
    // The server catches what its factory throws: a kit's fixture missing here skips the test before it starts.
    fl_fg_fixture(FL_LN_HANDLE);
    $in = fopen('php://memory', 'r+');
    fwrite($in, implode("\n", $lines) . "\n");
    rewind($in);
    $out = fopen('php://memory', 'r+');
    $made = [];
    Stdio::serve($in, $out, static function (?string $client) use (&$made): McpServer {
        $made[] = $client;

        return new McpServer(fl_mcp_tools(fl_mcp_harness())[0], '2.8.0', 'Craft Base');
    });
    rewind($out);
    $output = array_values(array_filter(explode("\n", (string) stream_get_contents($out)), static fn (string $line): bool => $line !== ''));

    return [array_map(static fn (string $line): array => json_decode($line, true, 512, JSON_THROW_ON_ERROR), $output), $made];
}

it('answers each request on a line of its own, nothing to a notification, and stops when the input ends', function () {
    [$answers, $made] = fl_io_serve([
        '{"jsonrpc":"2.0","id":1,"method":"initialize","params":{"protocolVersion":"2025-06-18","clientInfo":{"name":"claude-code","version":"2.1.310"}}}',
        '{"jsonrpc":"2.0","method":"notifications/initialized"}',
        '',
        '{"jsonrpc":"2.0","id":2,"method":"tools/list"}',
        '{"jsonrpc":"2.0","id":3,"method":"tools/call","params":{"name":"list_reviews","arguments":{}}}',
    ]);

    expect(array_column($answers, 'id'))->toBe([1, 2, 3])
        ->and($answers[0]['result']['protocolVersion'])->toBe('2025-06-18')
        ->and(count($answers[1]['result']['tools']))->toBe(6)
        ->and($answers[2]['result']['content'][0]['type'])->toBe('text')
        ->and($made)->toBe(['claude-code']);
});

it('answers a line that is no JSON with a parse error, and goes on', function () {
    [$answers] = fl_io_serve(['{not json', '{"jsonrpc":"2.0","id":7,"method":"ping"}']);

    expect($answers[0])->toMatchArray(['jsonrpc' => '2.0', 'id' => null])
        ->and($answers[0]['error']['code'])->toBe(McpServer::PARSE_ERROR)
        ->and($answers[1])->toBe(['jsonrpc' => '2.0', 'id' => 7, 'result' => []]);
});

it('answers a request its server fails on with an internal error, and goes on', function () {
    fl_fg_fixture(FL_LN_HANDLE);
    $in = fopen('php://memory', 'r+');
    fwrite($in, '{"jsonrpc":"2.0","id":1,"method":"ping"}' . "\n" . '{"jsonrpc":"2.0","id":2,"method":"ping"}' . "\n");
    rewind($in);
    $out = fopen('php://memory', 'r+');
    $made = 0;
    Stdio::serve($in, $out, static function (?string $client) use (&$made): McpServer {
        return ++$made === 1 ? throw new RuntimeException('The database is gone.') : new McpServer(fl_mcp_tools(fl_mcp_harness())[0], '2.8.0', 'Craft Base');
    });
    rewind($out);
    $answers = array_map(static fn (string $line): array => json_decode($line, true, 512, JSON_THROW_ON_ERROR), array_values(array_filter(explode("\n", (string) stream_get_contents($out)))));

    expect($answers)->toHaveCount(2)
        ->and($answers[0])->toBe(['jsonrpc' => '2.0', 'id' => 1, 'error' => ['code' => McpServer::INTERNAL_ERROR, 'message' => 'The server could not answer: RuntimeException: The database is gone.']])
        ->and($answers[1])->toBe(['jsonrpc' => '2.0', 'id' => 2, 'result' => []]);
});

it('runs its check before each message, the database\'s in the console, a failed check answering that message alone', function () {
    fl_fg_fixture(FL_LN_HANDLE);
    $in = fopen('php://memory', 'r+');
    fwrite($in, '{"jsonrpc":"2.0","id":1,"method":"ping"}' . "\n\n" . '{"jsonrpc":"2.0","id":2,"method":"ping"}' . "\n");
    rewind($in);
    $out = fopen('php://memory', 'r+');
    $checks = 0;
    Stdio::serve($in, $out, static fn (?string $client): McpServer => new McpServer(fl_mcp_tools(fl_mcp_harness())[0], '2.8.0', 'Craft Base'), static function () use (&$checks): void {
        if (++$checks === 1) {
            throw new RuntimeException('MySQL server has gone away');
        }
    });
    rewind($out);
    $answers = array_map(static fn (string $line): array => json_decode($line, true, 512, JSON_THROW_ON_ERROR), array_values(array_filter(explode("\n", (string) stream_get_contents($out)))));

    expect($checks)->toBe(2)
        ->and($answers[0]['error']['code'])->toBe(McpServer::INTERNAL_ERROR)
        ->and($answers[1])->toBe(['jsonrpc' => '2.0', 'id' => 2, 'result' => []]);
});

it('makes the server for the client named first, in server/discover\'s _meta as Claude Code sends it, or in a later initialize', function () {
    $discover = '{"jsonrpc":"2.0","id":"server-discover-probe-1","method":"server/discover","params":{"_meta":{"io.modelcontextprotocol/protocolVersion":"2026-07-28","io.modelcontextprotocol/clientInfo":{"name":"claude-code","title":"Claude Code","version":"2.1.310"}}}}';
    $initialize = '{"jsonrpc":"2.0","id":1,"method":"initialize","params":{"protocolVersion":"2025-11-25","clientInfo":{"name":"claude-code","title":"Claude Code"}}}';
    [$answers, $made] = fl_io_serve([$discover, $initialize]);
    [, $late] = fl_io_serve(['{"jsonrpc":"2.0","id":0,"method":"ping"}', $initialize, '{"jsonrpc":"2.0","id":2,"method":"ping"}']);

    expect($answers[0]['error']['code'])->toBe(McpServer::METHOD_NOT_FOUND)
        ->and($answers[1]['result']['protocolVersion'])->toBe('2025-11-25')
        ->and($made)->toBe(['Claude Code'])
        ->and($late)->toBe([null, 'Claude Code']);
});

it('names the client by initialize\'s title, else its name, and none for any other first message', function () {
    expect(Stdio::clientOf(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => ['clientInfo' => ['name' => 'claude-code', 'title' => 'Claude Code']]]))->toBe('Claude Code')
        ->and(Stdio::clientOf(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => ['clientInfo' => ['name' => 'claude-code']]]))->toBe('claude-code')
        ->and(Stdio::clientOf(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => []]))->toBeNull()
        ->and(Stdio::clientOf(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping']))->toBeNull()
        ->and(Stdio::clientOf(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list', 'params' => ['_meta' => ['io.modelcontextprotocol/clientInfo' => ['name' => 'cursor']]]]))->toBe('cursor');
});
