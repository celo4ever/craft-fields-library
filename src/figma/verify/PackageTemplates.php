<?php

namespace celo4ever\fieldslibrary\figma\verify;

use celo4ever\fieldslibrary\render\TemplateEngine;
use Twig\Environment;
use Twig\Error\LoaderError;
use Twig\Extension\ExtensionInterface;
use Twig\Loader\LoaderInterface;
use Twig\Source;

/**
 * The templates Verify renders a package with before it is installed: '_fl/<handle>/…' from the package
 * built in the workspace, every other '_fl/…' from the component directories the site already has (the
 * plugin's first), as Craft's '_fl' root resolves them. A plain Twig environment, so rendering touches no
 * Craft state.
 *
 * @internal
 */
final class PackageTemplates implements TemplateEngine, LoaderInterface
{
    private readonly Environment $twig;

    // Pre:  $packageDir is the built package of $handle; $roots are component parent directories, in
    //       precedence order; $extensions are Twig extensions (the FlExtension)
    // Post: the engine is ready
    public function __construct(private readonly string $handle, private readonly string $packageDir, private readonly array $roots, ExtensionInterface ...$extensions)
    {
        $this->twig = new Environment($this, ['autoescape' => 'html', 'cache' => false, 'strict_variables' => false]);
        foreach ($extensions as $extension) {
            $this->twig->addExtension($extension);
        }
    }

    // Pre:  none
    // Post: as TemplateEngine::exists()
    public function exists(string $template): bool
    {
        return $this->path($template) !== null;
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
    // Post: returns the file $name resolves to, or null
    private function path(string $name): ?string
    {
        if (!str_starts_with($name, '_fl/')) {
            return null;
        }
        $relative = substr($name, 4);
        if (str_starts_with($relative, $this->handle . '/')) {
            $file = $this->packageDir . '/' . substr($relative, strlen($this->handle) + 1);

            return is_file($file) ? $file : null;
        }
        foreach ($this->roots as $root) {
            if (is_file($root . '/' . $relative)) {
                return $root . '/' . $relative;
            }
        }

        return null;
    }
}
