<?php

namespace celo4ever\fieldslibrary\figma\extract;

/**
 * A Figma node address: a figma.com/design (or /file) URL with node-id, or '<fileKey>:<nodeId>' written
 * as '<fileKey>/220:4217'. A branch URL addresses its branch key.
 *
 * @internal
 */
final class FigmaUrl
{
    // Pre:  none
    // Post: returns ['fileKey' => …, 'nodeId' => '220:4217']; throws \InvalidArgumentException when $input
    //       names no file key and node id
    public static function parse(string $input): array
    {
        $input = trim($input);
        if (preg_match('#^([0-9A-Za-z]{22,128})/(\d+[:-]\d+)$#D', $input, $m) === 1) {
            return ['fileKey' => $m[1], 'nodeId' => str_replace('-', ':', $m[2])];
        }
        $parts = parse_url($input);
        $path = is_array($parts) ? ($parts['path'] ?? '') : '';
        if (preg_match('#/(?:design|file)/([0-9A-Za-z]{22,128})(?:/branch/([0-9A-Za-z]{22,128}))?#', $path, $m) !== 1) {
            throw new \InvalidArgumentException("Not a Figma design URL or '<fileKey>/<nodeId>': {$input}");
        }
        parse_str($parts['query'] ?? '', $query);
        $node = is_string($query['node-id'] ?? null) ? $query['node-id'] : '';
        if (preg_match('/^\d+[:-]\d+$/D', $node) !== 1) {
            throw new \InvalidArgumentException("The URL names no node (node-id=…): {$input}");
        }

        return ['fileKey' => ($m[2] ?? '') !== '' ? $m[2] : $m[1], 'nodeId' => str_replace('-', ':', $node)];
    }
}
