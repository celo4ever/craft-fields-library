<?php

namespace celo4ever\fieldslibrary\line\channels;

use celo4ever\fieldslibrary\controllers\PresetsCpController;

/**
 * The links of an item of the line (docs/figma/ASSEMBLY-LINE.md §3, §7): a layer of its Figma file, its imported
 * package's preset editor in the CP's Imports section, opened on a node (?node=<id>), and its review page there.
 * The CP URL is built by the injected $cpUrl, Craft's UrlHelper::cpUrl() in the console and the CP.
 *
 * @internal
 */
final class Links
{
    public const FIGMA_BASE = 'https://www.figma.com/design/';

    // Pre:  $fileKey is the item's Figma file; $handle its imported component, or null when it is not imported;
    //       $cpUrl(path, params) returns the CP URL of a CP path with its query parameters
    // Post: the links of that item
    public function __construct(
        private readonly string $fileKey,
        private readonly ?string $handle,
        private readonly \Closure $cpUrl,
    ) {
    }

    // Pre:  none
    // Post: returns the Figma URL of layer $nodeId of the file, https://www.figma.com/design/<fileKey>?node-id=<id>,
    //       the id's ':' written '-' as Figma's URLs do (and the rest URL-encoded); the file's URL for null
    public static function figma(string $fileKey, ?string $nodeId): string
    {
        $url = self::FIGMA_BASE . rawurlencode($fileKey);

        return $nodeId === null || $nodeId === '' ? $url : $url . '?node-id=' . rawurlencode(str_replace(':', '-', $nodeId));
    }

    // Pre:  none
    // Post: returns figma() of the item's file
    public function figmaNode(?string $nodeId): string
    {
        return self::figma($this->fileKey, $nodeId);
    }

    // Pre:  $cmsNode is a node key ('<id>', or '<id>#<n>' for a list's n-th item) or null; $breakpoint a breakpoint
    //       or null
    // Post: returns the CP URL of preset $presetUid's editor in the Imports section,
    //       <componentPath>/<uid>[?node=<id>][&breakpoint=<bp>] (PresetsCpController::componentPath(),
    //       EditorController's imports route), the node its element (a list item's is the list template's, the one
    //       the editor selects) and the breakpoint the one it previews; null when the item is not imported or no
    //       preset is given
    public function editor(?string $presetUid, ?string $cmsNode = null, ?string $breakpoint = null): ?string
    {
        if ($this->handle === null || $presetUid === null || $presetUid === '') {
            return null;
        }
        $element = $cmsNode === null ? '' : explode('#', $cmsNode, 2)[0];
        $params = array_filter(['node' => $element, 'breakpoint' => $breakpoint ?? ''], static fn (string $value): bool => $value !== '');

        return ($this->cpUrl)(PresetsCpController::componentPath($this->handle, $this->fileKey) . '/' . $presetUid, $params);
    }

    // Pre:  $nodeId is the item's Figma node
    // Post: returns the CP URL of the item's review page (PresetsCpController::reviewPath()): under its component for
    //       an imported item, else under its file and node
    public function review(string $nodeId): string
    {
        return ($this->cpUrl)(PresetsCpController::reviewPath($this->fileKey, $this->handle, $nodeId), []);
    }
}
