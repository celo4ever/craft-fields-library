<?php

namespace celo4ever\fieldslibrary\render;

// Renders component and fragment templates by name ('_fl/<component>/templates/<variant>.twig'). The
// Craft implementation renders in site template mode, where a site file under templates/_fl/ wins over
// the plugin's src/components/ (P3-CONTRACTS §1); tests use a plain Twig environment.
/** @internal */
interface TemplateEngine
{
    // Pre:  none
    // Post: returns true if $template resolves
    public function exists(string $template): bool;

    // Pre:  exists($template)
    // Post: returns the rendered HTML of $template with exactly $context as its variables
    public function render(string $template, array $context): string;
}
