<?php

use celo4ever\fieldslibrary\assetbundles\EditorAsset;

// Pre:  $files maps relative paths to contents
// Post: returns a temp build directory holding them
function fl_ea_dir(array $files): string
{
    $dir = sys_get_temp_dir() . '/fl-ea-' . bin2hex(random_bytes(4));
    foreach ($files as $path => $content) {
        @mkdir(dirname("{$dir}/{$path}"), 0777, true);
        file_put_contents("{$dir}/{$path}", $content);
    }

    return $dir;
}

describe('EditorAsset::entryCss', function () {
    it('collects the entry css and the css of its imported chunks, imports first, once each', function () {
        $dir = fl_ea_dir(['.vite/manifest.json' => json_encode([
            'pages/editor/main.ts' => ['file' => 'editor.js', 'name' => 'editor', 'isEntry' => true, 'imports' => ['_shared.js', '_thumb.js'], 'css' => ['assets/editor.css']],
            '_shared.js' => ['file' => 'chunks/shared.js', 'css' => ['assets/useBeforeUnload.css']],
            '_thumb.js' => ['file' => 'chunks/thumb.js', 'imports' => ['_shared.js'], 'css' => ['assets/PresetThumb.css']],
            'pages/index/main.ts' => ['file' => 'index.js', 'name' => 'index', 'isEntry' => true, 'css' => ['assets/index.css']],
        ])]);

        expect(EditorAsset::entryCss($dir, 'editor'))->toBe(['assets/useBeforeUnload.css', 'assets/PresetThumb.css', 'assets/editor.css'])
            ->and(EditorAsset::entryCss($dir, 'index'))->toBe(['assets/index.css'])
            ->and(EditorAsset::entryCss($dir, 'brand'))->toBe([]);
    });

    it('falls back to assets/<entry>.css without a manifest', function () {
        $dir = fl_ea_dir(['assets/editor.css' => 'a{}']);

        expect(EditorAsset::entryCss($dir, 'editor'))->toBe(['assets/editor.css'])
            ->and(EditorAsset::entryCss($dir, 'index'))->toBe([]);
    });
});
