<?php

namespace celo4ever\fieldslibrary\line\channels;

use craft\helpers\App;
use celo4ever\fieldslibrary\figma\extract\FigmaDevResources;
use celo4ever\fieldslibrary\figma\extract\RestFigmaSource;

/**
 * The link from a component set in Figma to its review page in the CMS (docs/figma/ASSEMBLY-LINE.md §4, §10.10): a Dev
 * resource Dev Mode shows on the set once a person gives its import the Ok, from the console or the CP. The CMS
 * keeps no record of it: its own is the set's Dev resource named NAME, found again in Figma, so linking twice
 * changes nothing and the designers' own links are never touched. A refusal never undoes the verdict: each call
 * answers why it could not link instead of throwing.
 *
 * @internal
 */
final class DevResourceLink
{
    public const NAME = 'Fields Library review';

    // Pre:  $figma reads and writes the Dev resources
    // Post: the link is ready; nothing is read or written until link() or unlink()
    public function __construct(private readonly FigmaDevResources $figma)
    {
    }

    // Pre:  $env, when given, returns an environment variable's value (App::env() by default); $client, when given,
    //       returns the Dev resources client of a token (the REST API by default)
    // Post: returns the link over $client(FIGMA_TOKEN), or null when FIGMA_TOKEN is not set
    public static function craft(?\Closure $env = null, ?\Closure $client = null): ?self
    {
        $token = ($env ?? static fn (string $name): mixed => App::env($name))('FIGMA_TOKEN');
        if (!is_string($token) || $token === '') {
            return null;
        }

        return new self(($client ?? static fn (string $token): FigmaDevResources => new RestFigmaSource($token))($token));
    }

    // Pre:  $nodeId is the item's component set in file $fileKey; $url its review page, absolute
    // Post: the set holds one Dev resource named NAME, at $url: kept when it is there, else posted after the ones of
    //       that name at another URL are deleted; returns null, or why Figma did not let it (a refusal's message)
    public function link(string $fileKey, string $nodeId, string $url): ?string
    {
        return self::reason(function () use ($fileKey, $nodeId, $url): void {
            $ours = $this->ours($fileKey, $nodeId);
            if (in_array($url, array_column($ours, 'url'), true)) {
                return;
            }
            foreach ($ours as $resource) {
                $this->figma->deleteDevResource($fileKey, (string) $resource['id']);
            }
            $this->figma->postDevResource($fileKey, $nodeId, self::NAME, $url);
        });
    }

    // Pre:  as link()
    // Post: the set holds no Dev resource named NAME; returns null, or why Figma did not let it
    public function unlink(string $fileKey, string $nodeId): ?string
    {
        return self::reason(function () use ($fileKey, $nodeId): void {
            foreach ($this->ours($fileKey, $nodeId) as $resource) {
                $this->figma->deleteDevResource($fileKey, (string) $resource['id']);
            }
        });
    }

    // Pre:  none
    // Post: returns the set's Dev resources named NAME
    private function ours(string $fileKey, string $nodeId): array
    {
        return array_values(array_filter($this->figma->devResources($fileKey, $nodeId), static fn (array $resource): bool => ($resource['name'] ?? null) === self::NAME));
    }

    // Pre:  $work calls Figma
    // Post: runs it; returns null, or the message of the \RuntimeException (a FigmaRefusal among them) it threw
    private static function reason(\Closure $work): ?string
    {
        try {
            $work();
        } catch (\RuntimeException $e) {
            return $e->getMessage();
        }

        return null;
    }
}
