<?php

namespace celo4ever\fieldslibrary\packages\structure;

use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\render\RenderEngine;

/**
 * The draft preview (docs/specs/STRUCTURE-MODE.md §4.4): a structure document's package written to a scratch folder of
 * its own, outside every package, and rendered in preview mode by the engine that renders a package not installed
 * (figma\verify\PreviewRenderer::engineFor(), the importer's «Check automatically» and figma-verify path). The folder is
 * keyed by the files' hash, so PHP's opcache never serves a stale manifest; neither Craft nor a package is written.
 *
 * @internal
 */
final class StructurePreview
{
    // How many draft folders a preview keeps: enough for an editing session, never a disk's worth.
    public const KEEP = 20;

    private const MAX_AGE = 86400;

    // Pre:  $root is a writable folder only this class writes into; $engineFor(handle, packageDir) returns a render
    //       engine over the site's components and that package, which wins its handle
    // Post: the preview writes and renders under $root
    public function __construct(private readonly string $root, private readonly Registry $registry, private readonly \Closure $engineFor)
    {
    }

    // Pre:  none
    // Post: returns {html, notes} of the draft's default preset rendered with $settings in preview mode, $options (the
    //       editor's states, repeat) passed on; throws StructureException for an invalid document, writing nothing; scratch
    //       folders older than a day are removed
    public function render(array $document, array $settings, array $options = []): array
    {
        $document = StructureDocument::read($document);
        $dir = $this->folder($document);
        $this->prune(dirname($dir, 2));
        /** @var RenderEngine $engine */
        $engine = ($this->engineFor)($document['handle'], $dir);
        $result = $engine->renderWithNotes($document['handle'], null, ['mode' => RenderEngine::MODE_PREVIEW, 'variant' => 'default', 'settings' => $settings] + $options);

        return $result ?? ['html' => '', 'notes' => ["{$document['handle']} did not render"]];
    }

    // Pre:  $document is StructureDocument::read()'s
    // Post: returns its package folder, <root>/<sha1 of its files>/_fl/<handle>, written when it does not exist yet
    public function folder(array $document): string
    {
        $files = StructurePackage::files($document, $this->registry);
        $dir = $this->root . '/' . sha1(serialize($files)) . "/_fl/{$document['handle']}";
        if (!is_dir($dir)) {
            foreach ($files as $path => $bytes) {
                if (!is_dir(dirname("{$dir}/{$path}"))) {
                    mkdir(dirname("{$dir}/{$path}"), 0775, true);
                }
                file_put_contents("{$dir}/{$path}", $bytes);
            }
        }

        return $dir;
    }

    // Pre:  $current is the folder in use
    // Post: of the other draft folders under the root (real folders named by a files hash, as folder() names them),
    //       those older than MAX_AGE and all but the KEEP newest are removed; a link is never followed nor removed, and
    //       nothing else is touched, whatever the root holds
    private function prune(string $current): void
    {
        $drafts = [];
        foreach (glob($this->root . '/*', GLOB_ONLYDIR) ?: [] as $folder) {
            if ($folder !== $current && !is_link($folder) && preg_match('/^[0-9a-f]{40}$/D', basename($folder)) === 1) {
                $drafts[$folder] = (int) filemtime($folder);
            }
        }
        arsort($drafts);
        $rank = 0;
        foreach ($drafts as $folder => $time) {
            if (++$rank > self::KEEP || $time < time() - self::MAX_AGE) {
                self::remove($folder);
            }
        }
    }

    // Pre:  $path is a real draft folder under the root
    // Post: it is deleted with everything in it; a link inside is neither followed nor removed, so a folder that holds
    //       one stays
    private static function remove(string $path): void
    {
        $links = false;
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST) as $item) {
            if ($item->isLink()) {
                $links = true;
            } elseif ($item->isDir()) {
                @rmdir($item->getPathname());
            } else {
                unlink($item->getPathname());
            }
        }
        if (!$links) {
            rmdir($path);
        }
    }
}
