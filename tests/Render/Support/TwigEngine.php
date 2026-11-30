<?php

namespace celo4ever\fieldslibrary\tests\Render\Support;

use celo4ever\fieldslibrary\render\TemplateEngine;
use Twig\Environment;
use Twig\Error\LoaderError;
use Twig\Loader\LoaderInterface;
use Twig\Source;

/**
 * TemplateEngine over a plain Twig environment that resolves names the way Craft's site mode does for
 * the '_fl' root: '<overrideDir>/<name>' first (a site's templates/ folder), then '_fl/…' under the
 * plugin's src/components. strict_variables is on, as in Craft's devMode, so a template reading an
 * undeclared variable fails the test; Craft's |t filter is Translations'.
 */
final class TwigEngine implements TemplateEngine, LoaderInterface
{
    public readonly Environment $twig;

    // Pre:  $extensions are Twig extensions to add (the FlExtension); $overrideDir, when given, plays the
    //       site templates folder
    // Post: the engine is ready
    public function __construct(array $extensions = [], private readonly ?string $overrideDir = null)
    {
        $this->twig = new Environment($this, ['strict_variables' => true, 'autoescape' => 'html', 'cache' => false]);
        $this->twig->addExtension(new Translations());
        foreach ($extensions as $extension) {
            $this->twig->addExtension($extension);
        }
    }

    // Pre:  none
    // Post: as TemplateEngine::exists()
    public function exists(string $name): bool
    {
        return $this->path($name) !== null;
    }

    // Pre:  as TemplateEngine::render()
    // Post: as TemplateEngine::render()
    public function render(string $template, array $context): string
    {
        return $this->twig->render($template, $context);
    }

    // Pre:  none
    // Post: as LoaderInterface::getSourceContext(); throws LoaderError for an unknown name
    public function getSourceContext(string $name): Source
    {
        $path = $this->path($name) ?? throw new LoaderError("Template '{$name}' not found.");

        return new Source((string) file_get_contents($path), $name, $path);
    }

    // Pre:  none
    // Post: as LoaderInterface::getCacheKey()
    public function getCacheKey(string $name): string
    {
        return $this->path($name) ?? throw new LoaderError("Template '{$name}' not found.");
    }

    // Pre:  none
    // Post: as LoaderInterface::isFresh()
    public function isFresh(string $name, int $time): bool
    {
        return true;
    }

    // Pre:  none
    // Post: returns the file $name resolves to: the override folder first, then '_fl/' under src/components;
    //       '_fl-original/' resolves under src/components only, as Craft resolves it past the site's overrides
    private function path(string $name): ?string
    {
        if (str_starts_with($name, '_fl-original/')) {
            $file = dirname(__DIR__, 3) . '/src/components/' . substr($name, strlen('_fl-original/'));

            return is_file($file) ? $file : null;
        }
        if ($this->overrideDir !== null && is_file($this->overrideDir . '/' . $name)) {
            return $this->overrideDir . '/' . $name;
        }
        if (str_starts_with($name, '_fl/')) {
            $file = dirname(__DIR__, 3) . '/src/components/' . substr($name, 4);

            return is_file($file) ? $file : null;
        }

        return null;
    }
}
