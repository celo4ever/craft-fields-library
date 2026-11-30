<?php

use celo4ever\fieldslibrary\mcp\McpServer;
use celo4ever\fieldslibrary\mcp\Tools;

require_once __DIR__ . '/support.php';

// The CMS connector's protocol (docs/figma/ASSEMBLY-LINE.md §12): JSON-RPC 2.0 as the Model Context Protocol uses it,
// one request per POST; and its tool list, pinned, since its descriptions are what Claude reads to use the tools.

const FL_MCP_TOOLS_PIN = __DIR__ . '/../golden/mcp/tools.json';

// Pre:  none
// Post: returns a server over the fixture's tools on a site named Craft Base
function fl_mcp_server(): McpServer
{
    return new McpServer(fl_mcp_tools(fl_mcp_harness())[0], '2.9.0', 'Craft Base');
}

it('negotiates the protocol version, offers tools only and says how they are meant to be used', function () {
    $server = fl_mcp_server();
    $known = $server->handle(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => ['protocolVersion' => '2025-06-18', 'capabilities' => [], 'clientInfo' => ['name' => 'claude-ai', 'version' => '1.0']]]);
    $unknown = $server->handle(['jsonrpc' => '2.0', 'id' => 2, 'method' => 'initialize', 'params' => ['protocolVersion' => '2024-11-05']]);

    expect($known['result']['protocolVersion'])->toBe('2025-06-18')
        ->and($unknown['result']['protocolVersion'])->toBe('2025-11-25')
        ->and($known['result']['capabilities'])->toBe(['tools' => ['listChanged' => false]])
        ->and($known['result']['serverInfo'])->toBe(['name' => 'fields-library', 'title' => 'Fields Library', 'version' => '2.9.0'])
        ->and($known['result']['instructions'])->toStartWith('The import line of Craft Base:')
        ->and($known['result']['instructions'])->toContain('Never give the verdict');
});

it('answers ping, lists the tools and calls one', function () {
    $server = fl_mcp_server();
    $call = $server->handle(['jsonrpc' => '2.0', 'id' => 'c', 'method' => 'tools/call', 'params' => ['name' => 'list_reviews', 'arguments' => []]]);

    expect(json_encode($server->handle(['jsonrpc' => '2.0', 'id' => 0, 'method' => 'ping'])))->toBe('{"jsonrpc":"2.0","id":0,"result":{}}')
        ->and(array_column($server->handle(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])['result']['tools'], 'name'))->toBe(['list_reviews', 'get_review', 'get_preset', 'update_preset', 'resolve_problem', 'request_check'])
        ->and($call['id'])->toBe('c')
        ->and($call['result']['content'][0]['type'])->toBe('text');
});

it('answers nothing to a notification or a client\'s response, and a JSON-RPC error to anything it cannot run', function () {
    $server = fl_mcp_server();
    $code = static fn (mixed $message): ?int => $server->handle($message)['error']['code'] ?? null;

    expect($server->handle(['jsonrpc' => '2.0', 'method' => 'notifications/initialized']))->toBeNull()
        ->and($server->handle(['jsonrpc' => '2.0', 'id' => 4, 'result' => []]))->toBeNull()
        ->and($code([['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping']]))->toBe(McpServer::INVALID_REQUEST)
        ->and($code(['id' => 1, 'method' => 'ping']))->toBe(McpServer::INVALID_REQUEST)
        ->and($code(['jsonrpc' => '2.0', 'id' => 1]))->toBe(McpServer::INVALID_REQUEST)
        ->and($code('ping'))->toBe(McpServer::INVALID_REQUEST)
        ->and($code(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'resources/list']))->toBe(McpServer::METHOD_NOT_FOUND)
        ->and($code(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'give_verdict', 'arguments' => []]]))->toBe(McpServer::INVALID_PARAMS)
        ->and($code(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'get_review', 'arguments' => 'x']]))->toBe(McpServer::INVALID_PARAMS);
});

it('lists the tools as pinned', function () {
    $text = json_encode(Tools::definitions(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
    if (getenv('FL_UPDATE_GOLDENS') === '1') {
        @mkdir(dirname(FL_MCP_TOOLS_PIN), 0777, true);
        file_put_contents(FL_MCP_TOOLS_PIN, $text);
    }

    expect(is_file(FL_MCP_TOOLS_PIN))->toBeTrue('tests/golden/mcp/tools.json is missing: run with FL_UPDATE_GOLDENS=1')
        ->and($text)->toBe((string) file_get_contents(FL_MCP_TOOLS_PIN));
});
