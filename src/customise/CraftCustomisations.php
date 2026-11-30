<?php

namespace celo4ever\fieldslibrary\customise;

use Craft;
use celo4ever\fieldslibrary\BaseFields;
use celo4ever\fieldslibrary\manifest\ComponentLibrary;

/**
 * Customisations over a running site: the component library's folders, its imports, the site's templates/_fl
 * overrides and the originals folder, read for Customisations::of().
 *
 * @internal
 */
final class CraftCustomisations
{
    // Pre:  the plugin is installed
    // Post: returns the originals folder, beside the site's components folder (fields-library/originals by default)
    public static function originalsRoot(): string
    {
        return dirname(rtrim((string) Craft::getAlias(BaseFields::componentsService()->siteComponentsPath), '/')) . '/originals';
    }

    // Pre:  Craft is running
    // Post: returns the site's component templates folder, <site templates>/_fl
    public static function overridesRoot(): string
    {
        return rtrim(Craft::$app->getPath()->getSiteTemplatesPath(), '/') . '/_fl';
    }

    // Pre:  the plugin is installed
    // Post: returns Customisations::of() for the site as it is now
    public static function current(): array
    {
        $components = BaseFields::componentsService();
        $library = $components->getLibrary();
        $imports = $components->getImports();
        $site = rtrim((string) Craft::getAlias($components->siteComponentsPath), '/');

        return Customisations::of(
            self::components($library, $site, static fn (string $handle): bool => $imports->importOf($handle) !== null, static fn (string $handle): bool => ($imports->originOf($handle)['detached'] ?? false) === true),
            self::overrides(self::overridesRoot()),
            Originals::read(self::originalsRoot()),
            self::originalsRoot(),
            static fn (string $path): ?string => is_file($path) ? (string) file_get_contents($path) : null,
            static fn (string $dir): array => Originals::filesIn($dir),
        );
    }

    // Pre:  $site is the site's components folder; $isImport tells an import's handle, $isDetached a detached
    //       import's
    // Post: returns Customisations::of()'s components: per handle its winning folder, the folder of the source it
    //       replaced, whether it is a site package, an import or a detached import, and its variants' declared blocks
    //       (none for a component whose manifest does not load)
    public static function components(ComponentLibrary $library, string $site, \Closure $isImport, \Closure $isDetached): array
    {
        $out = [];
        $sources = $library->sources();
        foreach ($library->dirs() as $handle => $dir) {
            $handle = (string) $handle;
            $same = array_values(array_filter($sources, static fn (string $s): bool => basename($s) === $handle && rtrim($s, '/') !== rtrim($dir, '/')));
            try {
                $definition = $library->get($handle);
            } catch (\RuntimeException) {
                $definition = null;
            }
            $out[$handle] = [
                'dir' => $dir,
                'replaced' => $same === [] ? null : end($same),
                'site' => dirname(rtrim($dir, '/')) === $site,
                'import' => $isImport($handle),
                'detached' => $isDetached($handle),
                'structure' => is_file(rtrim($dir, '/') . '/structure.json'),
                'blocks' => $definition === null ? [] : array_combine($definition->variantNames(), array_map($definition->blocks(...), $definition->variantNames())),
            ];
        }

        return $out;
    }

    // Pre:  $root is the site's templates/_fl folder
    // Post: returns handle => variant => {path, text} for every <handle>/templates/<variant>.twig under $root, and
    //       Customisations::FRAGMENTS => name => {path, text} for every shared fragment _fragments/<name>.twig, each path
    //       relative to the site's templates folder
    public static function overrides(string $root): array
    {
        $out = [];
        foreach (glob(rtrim($root, '/') . '/*/templates/*.twig') ?: [] as $file) {
            $handle = basename(dirname($file, 2));
            $out[$handle][basename($file, '.twig')] = ['path' => '_fl/' . $handle . '/templates/' . basename($file), 'text' => (string) file_get_contents($file)];
        }
        foreach (glob(rtrim($root, '/') . '/' . Customisations::FRAGMENTS . '/*.twig') ?: [] as $file) {
            $out[Customisations::FRAGMENTS][basename($file, '.twig')] = ['path' => '_fl/' . Customisations::FRAGMENTS . '/' . basename($file), 'text' => (string) file_get_contents($file)];
        }

        return $out;
    }
}
