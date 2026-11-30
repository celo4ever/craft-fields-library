<?php

namespace celo4ever\fieldslibrary\forms;

use Twig\Markup;
use verbb\formie\elements\Form;
use verbb\formie\Formie;

// Formie's adapter (FORMS-PLUGINS.md §12.2, §18.5): its forms are elements, rendered by handle with Formie's own
// templates and theme, the theme taking the Brand through its custom properties (FormieTheme) and a preset's form
// parts through its theme config slots (FormieParts). Formie is optional, so only services\Forms builds this, and only
// while the plugin is enabled.
/** @internal */
final class FormieProvider implements FormProvider
{
    public const PLUGIN = 'formie';

    // Formie's stylesheets' cascade layers, in the order formie-base.css and formie-theme.css declare them.
    public const LAYERS = ['formie-base', 'formie-theme-base', 'formie-theme'];

    // Pre:  none
    // Post: returns 'formie'
    public static function plugin(): string
    {
        return self::PLUGIN;
    }

    // Pre:  none
    // Post: returns 'Formie'
    public static function name(): string
    {
        return 'Formie';
    }

    // Pre:  Formie is enabled
    // Post: returns Formie's enabled forms, handle => title, by title
    public function forms(): array
    {
        $forms = [];
        foreach (Form::find()->orderBy(['title' => SORT_ASC])->all() as $form) {
            if ($form instanceof Form && is_string($form->handle) && $form->handle !== '') {
                $forms[$form->handle] = (string) $form->title;
            }
        }

        return $forms;
    }

    // Pre:  none
    // Post: returns LAYERS
    public function cssLayers(): array
    {
        return self::LAYERS;
    }

    // Pre:  $parts is FormProvider::render()'s
    // Post: returns Formie's render options: the Brand on its theme (the form slot's cssVars) and $parts on their slots
    //       (FormieParts), which Formie merges over a site's own theme config; $inline puts the stylesheets beside the
    //       form and leaves the script out
    public static function renderOptions(bool $inline, array $parts = []): array
    {
        $options = ['themeConfig' => ['form' => ['cssVars' => FormieTheme::cssVars()]] + FormieParts::themeConfig($parts)];

        return $inline ? $options + ['outputCssLocation' => 'inside-form', 'outputJs' => false] : $options;
    }

    // Pre:  Formie is enabled; $sample as FormProvider::render()'s
    // Post: returns the form rendered by Formie with renderOptions($inline, $parts), in the state of $sample
    //       (FormieSample), after the adapter's stylesheet (FormieTheme::styles()), or null for a handle it lacks
    public function render(string $handle, bool $inline = false, array $parts = [], ?string $sample = null): ?Markup
    {
        $options = self::renderOptions($inline, $parts);
        $html = $sample === null
            ? Formie::$plugin?->getRendering()->renderForm($handle, $options)
            : FormieSample::render($handle, $options, $sample);

        return $html === null || (string) $html === '' ? $html : new Markup('<style>' . FormieTheme::styles() . '</style>' . $html, 'UTF-8');
    }
}
