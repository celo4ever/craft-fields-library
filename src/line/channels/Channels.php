<?php

namespace celo4ever\fieldslibrary\line\channels;

use craft\helpers\App;
use celo4ever\fieldslibrary\figma\extract\FigmaComments;
use celo4ever\fieldslibrary\figma\extract\RestFigmaSource;

/**
 * The channels of the import assembly line that can deliver on this site (docs/figma/ASSEMBLY-LINE.md §3, §7): the
 * CP offers a channel's action only when the registry holds it, and the API refuses a delivery through any other.
 * The report channel is always there; the Figma comment channel joins it when FIGMA_TOKEN is set. A token's scopes
 * cannot be read from the API, so the channel is offered on the token alone, and its post's 403 names a scope the
 * token lacks (§10.9).
 *
 * @internal
 */
final class Channels
{
    /** @var array<string, Channel> key => channel, in registration order */
    private array $channels = [];

    // Pre:  no two of $channels share a key
    // Post: the registry holds $channels, in the given order
    public function __construct(Channel ...$channels)
    {
        foreach ($channels as $channel) {
            $this->channels[$channel->key()] = $channel;
        }
    }

    // Pre:  $env, when given, returns an environment variable's value (App::env() by default); $client, when given,
    //       returns the comments client of a token (the REST API by default)
    // Post: returns the site's registry: the report channel, then the Figma comment channel over $client(FIGMA_TOKEN)
    //       when FIGMA_TOKEN is set
    public static function craft(?\Closure $env = null, ?\Closure $client = null): self
    {
        $token = ($env ?? static fn (string $name): mixed => App::env($name))('FIGMA_TOKEN');
        $channels = new self(new ReportChannel());
        if (!is_string($token) || $token === '') {
            return $channels;
        }
        $comments = ($client ?? static fn (string $token): FigmaComments => new RestFigmaSource($token))($token);

        return $channels->with(new FigmaCommentChannel($comments));
    }

    // Pre:  none
    // Post: returns a registry holding these channels and $channel after them (a channel of the same key replaced
    //       in its place)
    public function with(Channel $channel): self
    {
        $next = clone $this;
        $next->channels[$channel->key()] = $channel;

        return $next;
    }

    // Pre:  none
    // Post: returns the keys of the available channels, in registration order
    public function keys(): array
    {
        return array_keys($this->channels);
    }

    // Pre:  none
    // Post: returns whether channel $key is available
    public function has(string $key): bool
    {
        return isset($this->channels[$key]);
    }

    // Pre:  none
    // Post: returns channel $key, or null when it is not available
    public function get(string $key): ?Channel
    {
        return $this->channels[$key] ?? null;
    }

    // Pre:  none
    // Post: returns the available channels, in registration order
    public function all(): array
    {
        return array_values($this->channels);
    }
}
