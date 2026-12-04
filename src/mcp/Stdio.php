<?php

namespace celo4ever\fieldslibrary\mcp;

/**
 * The CMS connector's transport (docs/figma/ASSEMBLY-LINE.md §12): MCP's stdio, which Claude Code speaks to a server it
 * starts itself. Each line of the input is one JSON-RPC message and each answer is one line of the output, nothing
 * else written there. The server is made for the client the messages name: initialize's clientInfo, or the clientInfo
 * a newer client puts in a request's _meta (Claude Code first sends server/discover, answered as an unknown method).
 *
 * @internal
 */
final class Stdio
{
    // Pre:  $in and $out are open streams; $server(?string $client) returns the server for the client the messages
    //       name (clientOf()), null before one does
    // Post: answers every request line of $in on $out, one JSON line each, until $in ends; a notification or a client's
    //       response gets no line; a line that is no JSON gets a parse error with a null id; a request the server
    //       fails on (or fails to be made for) gets an internal error with its id, and the next line is read as
    //       usual; blank lines are skipped. The server is made on the first message, and made again once for the
    //       first client named after it. $before, when given, runs before each message is handled (the console's
    //       database check), its failure that message's internal error
    public static function serve(mixed $in, mixed $out, \Closure $server, ?\Closure $before = null): void
    {
        $handler = null;
        $client = null;
        while (($line = fgets($in)) !== false) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            try {
                $message = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
            } catch (\JsonException $e) {
                self::write($out, McpServer::error(null, McpServer::PARSE_ERROR, 'The line is not JSON: ' . $e->getMessage()));
                continue;
            }
            $named = self::clientOf($message);
            try {
                if ($before !== null) {
                    $before();
                }
                if ($handler === null || ($client === null && $named !== null)) {
                    $handler = $server($named);
                    $client = $named;
                }
                $answer = $handler->handle($message);
            } catch (\Throwable $e) {
                // The connection outlives one request: Claude Code keeps the server it started, so it would lose
                // every later answer.
                $answer = is_array($message) && array_key_exists('id', $message) ? McpServer::error($message['id'], McpServer::INTERNAL_ERROR, 'The server could not answer: ' . $e::class . ": {$e->getMessage()}") : null;
            }
            if ($answer !== null) {
                self::write($out, $answer);
            }
        }
    }

    // Pre:  $message is a decoded JSON-RPC message
    // Post: returns the client it names, its clientInfo's title, else its name: initialize's params.clientInfo, or a
    //       request's params._meta["io.modelcontextprotocol/clientInfo"]; else null
    public static function clientOf(mixed $message): ?string
    {
        if (!is_array($message) || !is_array($message['params'] ?? null)) {
            return null;
        }
        $params = $message['params'];
        $info = ($message['method'] ?? null) === 'initialize' ? ($params['clientInfo'] ?? null) : ($params['_meta']['io.modelcontextprotocol/clientInfo'] ?? null);
        if (!is_array($info)) {
            return null;
        }
        foreach (['title', 'name'] as $key) {
            if (is_string($info[$key] ?? null) && trim($info[$key]) !== '') {
                return trim($info[$key]);
            }
        }

        return null;
    }

    // Pre:  $answer encodes as JSON
    // Post: $answer is written to $out as one line and flushed, so the client reads it at once
    private static function write(mixed $out, array $answer): void
    {
        fwrite($out, json_encode($answer, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) . "\n");
        fflush($out);
    }
}
