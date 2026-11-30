<?php

namespace celo4ever\fieldslibrary\render;

// The base paths of the '_fl' site template root (P3-CONTRACTS §1). Craft tries a root's base paths in order, so they
// run against the component library's precedence: the directories of the last source first (event-registered, then
// the site's packages) and the plugin's src/components last. A site package that takes a shipped component's handle
// then renders its own templates, as its manifest already wins (ComponentLibrary), and the shipped fragments
// (_fl/_fragments) still resolve from the plugin. A site file under templates/_fl/ wins over all of them, since Craft
// checks the site's templates folder before any registered root.
/** @internal */
final class TemplateRoots
{
    // Pre:  $pluginDir is the plugin's components directory; $sources are the component directories of the library,
    //       in precedence order (ComponentLibrary::sources())
    // Post: returns the distinct parent directories of $sources other than $pluginDir, the latest source's first,
    //       followed by $pluginDir
    public static function for(string $pluginDir, array $sources): array
    {
        $pluginDir = rtrim($pluginDir, '/');
        $parents = [];
        foreach (array_reverse($sources) as $dir) {
            $parent = dirname(rtrim((string) $dir, '/'));
            if ($parent !== $pluginDir && !in_array($parent, $parents, true)) {
                $parents[] = $parent;
            }
        }

        return [...$parents, $pluginDir];
    }
}
