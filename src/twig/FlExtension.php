<?php

namespace celo4ever\fieldslibrary\twig;

use Twig\Extension\AbstractExtension;
use Twig\Extension\GlobalsInterface;

// Registers the 'fl' Twig global (P3-CONTRACTS §2.4) in every Twig environment it is added to (Craft adds
// a registered extension to both the site and the CP environment). The helper is created on first access
// of the global and builds the renderer only when a render method runs.
/** @internal */
final class FlExtension extends AbstractExtension implements GlobalsInterface
{
    private ?FlHelper $helper = null;

    // Pre:  $helperFactory returns the request's FlHelper
    // Post: the extension is ready
    public function __construct(private readonly \Closure $helperFactory)
    {
    }

    // Pre:  none
    // Post: returns ['fl' => the request's FlHelper]
    public function getGlobals(): array
    {
        return ['fl' => $this->helper ??= ($this->helperFactory)()];
    }
}
