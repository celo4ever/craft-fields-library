<?php

namespace celo4ever\fieldslibrary\render\views;

use celo4ever\fieldslibrary\animation\Snippet;
use Twig\Markup;

// A resolved 'animation' prop (docs/specs/ANIMATIONS.md): a scene pasted in the block's Animation field, which the image
// fragment draws in its slot instead of the image, in a capsule of its own (a shadow root), its colours the Brand's
// where the editor chose them.
/** @internal */
final class AnimationView
{
    // Pre:  $value is a value Snippet::value() wrote; $brandColor(slug) returns a Brand colour's CSS variable or null
    // Post: the view of $value
    private function __construct(
        private readonly array $value,
        private readonly \Closure $brandColor,
    ) {
    }

    // Pre:  $value is the Animation field's value (AnimationField::normalizeValue(), Snippet::value()'s); $brandColor
    //       as the constructor's
    // Post: returns its view; null for no scene
    public static function site(mixed $value, \Closure $brandColor): ?self
    {
        return is_array($value) && ($value['schema'] ?? null) === Snippet::SCHEMA && is_string($value['html'] ?? null) && $value['html'] !== '' && is_string($value['css'] ?? null)
            ? new self($value, $brandColor)
            : null;
    }

    // Pre:  none
    // Post: returns the scene's HTML, as the sanitizer wrote it, in the scene's root (Snippet::sceneHtml())
    public function html(): Markup
    {
        return new Markup(Snippet::sceneHtml($this->value), 'UTF-8');
    }

    // Pre:  none
    // Post: returns the capsule's style sheet (Snippet::capsuleCss()): its own rules, the scene's, then each colour the
    //       Brand stands in for; it holds no '<', so it cannot close the <style> it is written in
    public function styles(): Markup
    {
        return new Markup(Snippet::capsuleCss($this->value, $this->brandColor), 'UTF-8');
    }

    // Pre:  none
    // Post: returns what the scene shows, for screen readers; '' when it is decorative
    public function label(): string
    {
        return is_string($this->value['label'] ?? null) ? $this->value['label'] : '';
    }
}
