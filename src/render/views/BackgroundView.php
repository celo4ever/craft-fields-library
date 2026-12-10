<?php

namespace celo4ever\fieldslibrary\render\views;

// A resolved 'contentBackground' prop (docs/specs/P3-CONTRACTS.md §3.2; RI §4.1): the entry's own
// background image or video, from the ContentBlock fl_background_content (asset fl_image_video). Picking an
// asset is what shows it. Content holds the media only: a background colour is its preset's (bgColor), never
// the entry's, so no colour reaches the view.
//
// A template gives it to its node, fl.attrs(c, node, {background: …}): an image is the --fl-bg variable and the
// binding of the background image to it (binding(), the registry's system bgImage), since a bg-[url('…')] class is
// unique per asset URL and no build could compile it (fix N1); its size, position and repeat are the node's values.
// A video asset is neither: a CSS background cannot play it, so hasVideo() makes the templates render
// _fragments/background-video.twig under the content, in the stacking context the node's own values give it. As a CSS
// background an image is one URL, AssetView::backgroundUrl(), since a CSS background reads no srcset; so where the node
// covers or contains its box with it once, that fragment's layer draws it as an <img> instead, and the node takes
// neither the variable nor the binding (NodeClasses::bgLayer(), docs/specs/PERFORMANCE.md §4).
/** @internal */
final class BackgroundView
{
    // Pre:  $binding is the registry's system bgImage bundle
    // Post: the view holds the values unchanged
    public function __construct(
        public readonly ?AssetView $image,
        private readonly string $binding = '',
    ) {
    }

    // Pre:  none
    // Post: returns true when an image asset resolved (a video is hasVideo())
    public function hasImage(): bool
    {
        return $this->image !== null && $this->image->url !== '' && !$this->image->isVideo();
    }

    // Pre:  none
    // Post: returns true when a video asset resolved; a CSS background cannot play a video, so the templates
    //       render it as a layer under the content (_fragments/background-video.twig)
    public function hasVideo(): bool
    {
        return $this->image !== null && $this->image->url !== '' && $this->image->isVideo();
    }

    // Pre:  none
    // Post: returns "--fl-bg:url('<url>')", the image's backgroundUrl(), when hasImage(), else null
    public function cssVars(): ?string
    {
        return $this->hasImage() && $this->image !== null ? '--fl-bg:' . self::cssUrl($this->image->backgroundUrl()) : null;
    }

    // Pre:  none
    // Post: returns the binding of the node's background image to --fl-bg when hasImage(), else ''
    public function binding(): string
    {
        return $this->hasImage() ? $this->binding : '';
    }

    // Pre:  none
    // Post: returns url('<$url>') with backslashes, quotes and line breaks escaped for a CSS string
    public static function cssUrl(string $url): string
    {
        return "url('" . str_replace(['\\', "'", "\n", "\r"], ['\\\\', "\\'", '\\a ', '\\d '], $url) . "')";
    }
}
