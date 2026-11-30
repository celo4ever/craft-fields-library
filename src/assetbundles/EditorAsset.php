<?php

namespace celo4ever\fieldslibrary\assetbundles;

use craft\web\AssetBundle;
use craft\web\assets\cp\CpAsset;
use craft\web\View;

/**
 * The editor build (vite.editor.config.ts, docs/specs/P4-CONTRACTS.md §0.2.5): one ES module per CP page
 * in editor/, plus its CSS. The bundle itself registers nothing; a page calls registerEntry() for its own
 * entry, so each page loads only its code.
 *
 * @internal
 */
class EditorAsset extends AssetBundle
{
    // Pre:  none
    // Post: the bundle publishes src/assetbundles/editor and depends on the CP assets
    public function init(): void
    {
        $this->sourcePath = __DIR__ . '/editor';
        $this->depends = [CpAsset::class];

        parent::init();
    }

    // Pre:  $entry is an entry name of vite.editor.config.ts (editor, index, brand, picker, frame)
    // Post: the bundle is registered on $view, and the entry's module script and every stylesheet it needs
    //       are registered: its own and those of the shared chunks it imports, read from the Vite manifest
    //       (or assets/<entry>.css when the build has no manifest); returns the published base URL
    public static function registerEntry(View $view, string $entry): string
    {
        $bundle = $view->registerAssetBundle(self::class);
        foreach (self::entryCss((string) $bundle->sourcePath, $entry) as $file) {
            $view->registerCssFile("{$bundle->baseUrl}/{$file}", ['depends' => [self::class]]);
        }
        $view->registerJsFile("{$bundle->baseUrl}/{$entry}.js", ['type' => 'module', 'depends' => [self::class]]);

        return (string) $bundle->baseUrl;
    }

    // Pre:  $sourcePath is the build directory
    // Post: returns the stylesheet paths, relative to $sourcePath, that $entry needs: from .vite/manifest.json,
    //       the CSS of the entry chunk and of every chunk it imports (transitively, imports first), each once;
    //       without a manifest, assets/<entry>.css when it exists; [] otherwise
    public static function entryCss(string $sourcePath, string $entry): array
    {
        $manifestFile = $sourcePath . '/.vite/manifest.json';
        if (!is_file($manifestFile)) {
            return is_file("{$sourcePath}/assets/{$entry}.css") ? ["assets/{$entry}.css"] : [];
        }
        $manifest = json_decode((string) file_get_contents($manifestFile), true);
        if (!is_array($manifest)) {
            return [];
        }
        $key = null;
        foreach ($manifest as $chunkKey => $chunk) {
            if (($chunk['isEntry'] ?? false) && ($chunk['name'] ?? null) === $entry) {
                $key = (string) $chunkKey;
                break;
            }
        }
        $css = [];
        $seen = [];
        $walk = function (string $chunkKey) use (&$walk, &$css, &$seen, $manifest): void {
            if (isset($seen[$chunkKey]) || !isset($manifest[$chunkKey])) {
                return;
            }
            $seen[$chunkKey] = true;
            foreach ($manifest[$chunkKey]['imports'] ?? [] as $import) {
                $walk((string) $import);
            }
            foreach ($manifest[$chunkKey]['css'] ?? [] as $file) {
                $css[(string) $file] = true;
            }
        };
        if ($key !== null) {
            $walk($key);
        }

        return array_keys($css);
    }
}
