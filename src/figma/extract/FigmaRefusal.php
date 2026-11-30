<?php

namespace celo4ever\fieldslibrary\figma\extract;

/**
 * Figma answered a request with an error status (RestFigmaSource): its message says what was refused and what to
 * check (RestFigmaSource::refusal()). It carries the status, the token scope the request needs and, on a 429, the
 * seconds Figma asks to wait (Retry-After), so a caller tells a missing scope (403) from a rate limit and from the
 * rest. A token's scopes cannot be read from the API: a 403 is the only scope check.
 *
 * @internal
 */
final class FigmaRefusal extends \RuntimeException
{
    // Pre:  $message is refusal()'s; $status the HTTP status (>= 400); $scope the scope the request needs;
    //       $retryAfter the seconds of a 429's Retry-After, null when Figma gave none
    // Post: the refusal holds the given values
    public function __construct(
        string $message,
        public readonly int $status,
        public readonly string $scope,
        public readonly ?int $retryAfter = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    // Pre:  none
    // Post: returns whether Figma refused the token (403): a missing scope, an expired token or an account that
    //       cannot open the file
    public function forbidden(): bool
    {
        return $this->status === 403;
    }

    // Pre:  none
    // Post: returns whether Figma's rate limit stopped the request (429)
    public function rateLimited(): bool
    {
        return $this->status === 429;
    }
}
