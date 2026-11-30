<?php

namespace celo4ever\fieldslibrary\render\views;

use celo4ever\fieldslibrary\forms\FormProvider;
use Twig\Markup;

// A resolved 'form' prop: a form of the site's forms plugin, named by its handle (docs/internal/integrations/FORMS-PLUGINS.md
// §18.5). The site renders it through the plugin's adapter only when a template asks for html(), so a form whose node
// is hidden loads none of the plugin's assets. The preview shows preview(): the preset's form sample, else the plugin's
// first form, its stylesheets carried in the markup since the preview document prints no page head, so the preset is
// seen with a real form and the Brand on it; without a forms plugin or a form, sample(), a neutral form drawing, as
// AssetView::neutral() stands in for a missing sample image.
/** @internal */
final class FormView
{
    public const SAMPLE_WIDTH = 640;

    public const SAMPLE_HEIGHT = 352;

    // Two labelled fields side by side, a labelled message box and a button, drawn on a 640 × 352 canvas.
    private const SAMPLE_SVG = '<svg xmlns="http://www.w3.org/2000/svg" width="640" height="352" viewBox="0 0 640 352">'
        . '<g fill="#d4d4d8"><rect width="120" height="12" rx="6"/><rect x="330" width="120" height="12" rx="6"/>'
        . '<rect y="96" width="160" height="12" rx="6"/></g>'
        . '<g fill="#fff" stroke="#a1a1aa" stroke-width="2"><rect x="1" y="25" width="308" height="46" rx="6"/>'
        . '<rect x="331" y="25" width="308" height="46" rx="6"/><rect x="1" y="121" width="638" height="158" rx="6"/></g>'
        . '<rect y="304" width="140" height="48" rx="6" fill="#a1a1aa"/>'
        . '</svg>';

    /** @var array<string, Markup> the renders so far, by their parts */
    private array $html = [];

    // Pre:  $handle is null only for the sample
    // Post: the view is ready; nothing is rendered yet
    private function __construct(
        private readonly ?string $handle,
        private readonly ?FormProvider $provider,
        private readonly bool $inline = false,
    ) {
    }

    // Pre:  none
    // Post: returns the view of form $handle rendered by $provider; null without a handle or a forms plugin
    public static function site(?string $handle, ?FormProvider $provider): ?self
    {
        return $handle === null || $handle === '' || $provider === null ? null : new self($handle, $provider);
    }

    // Pre:  $handle is the preset's form sample, if any
    // Post: returns the preview's form, rendered inline: form $handle, or $provider's first form when $handle is none or
    //       names no form of it; sample() without a forms plugin or a form
    public static function preview(?FormProvider $provider, ?string $handle = null): self
    {
        $forms = $provider === null ? [] : $provider->forms();
        $chosen = $handle !== null && array_key_exists($handle, $forms) ? $handle : array_key_first($forms);

        return $chosen === null ? self::sample() : new self((string) $chosen, $provider, true);
    }

    // Pre:  none
    // Post: returns the preview's neutral form
    public static function sample(): self
    {
        return new self(null, null);
    }

    // Pre:  none
    // Post: returns the form's handle; null for the sample
    public function handle(): ?string
    {
        return $this->handle;
    }

    // Pre:  none
    // Post: returns true for the preview's neutral form
    public function isSample(): bool
    {
        return $this->handle === null;
    }

    // Pre:  none
    // Post: returns the sample's drawing as a data URI
    public function sampleSrc(): string
    {
        return 'data:image/svg+xml,' . rawurlencode(self::SAMPLE_SVG);
    }

    // Pre:  $parts is FormProvider::render()'s (the form node's parts, FlHelper::formParts()); $sample is null or a
    //       FormProvider::SAMPLE_* state (FlHelper::formSample())
    // Post: returns the form as its plugin renders it with $parts, in the state of $sample on the preview's form only
    //       (the site never shows one), rendered once per arguments; empty for the sample and for a handle the plugin
    //       has no form for
    public function html(array $parts = [], ?string $sample = null): Markup
    {
        $sample = $this->inline ? $sample : null;
        $key = json_encode([$parts, $sample], JSON_THROW_ON_ERROR);
        if (!isset($this->html[$key])) {
            $this->html[$key] = ($this->handle === null ? null : $this->provider?->render($this->handle, $this->inline, $parts, $sample)) ?? new Markup('', 'UTF-8');
        }

        return $this->html[$key];
    }
}
