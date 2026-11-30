<?php

namespace celo4ever\fieldslibrary\forms;

// The Brand on Formie's own theme (docs/integrations/FORMIE-WITH-FIELDS-LIBRARY.md §1): Formie draws its theme from
// --formie-* custom properties declared on .formie-form, and takes overrides per render as the form slot's cssVars,
// written inline on the <form>. Every value here is a reference to a Brand variable that brand/export always writes,
// never a copied colour, so a Brand change reaches the form without touching Formie. Each reads first the form theme a
// preset sets on the form's wrapper (the neutral --fl-form-* of controls/groups/form.php, P15), so its colours, corners
// and type are the preset's; the Brand's value is the fallback. Danger and success keep Formie's colours: the Brand has
// none.
/** @internal */
final class FormieTheme
{
    // The stops of the Brand's colour scales; Formie's 950 takes the Brand's darkest.
    private const STOPS = [50, 100, 200, 300, 400, 500, 600, 700, 800, 900];

    // The focus rings' colour: the form theme's, else the Brand's primary.
    private const FOCUS = 'var(--fl-form-focus, var(--fl-primary-500))';

    // Pre:  none
    // Post: returns the cssVars map, Formie variable => the form theme's value (--fl-form-*), else the Brand's: the
    //       principal font and body size, the primary and neutral scales, the primary colour as the library's primary
    //       buttons fill it (500, hover 600), the texts in the ink tokens, the controls' edge from neutral 500 and their
    //       focus rings (focusRing()), and the radii
    public static function cssVars(): array
    {
        $vars = [
            '--formie-font-family' => 'var(--fl-form-font, var(--fl-text-body-md-family))',
            '--formie-body-size' => 'var(--fl-form-size, var(--fl-text-body-md))',
        ];
        foreach (['primary', 'neutral'] as $scale) {
            foreach (self::STOPS as $stop) {
                $vars["--formie-{$scale}-{$stop}"] = "var(--fl-{$scale}-{$stop})";
            }
            $vars["--formie-{$scale}-950"] = "var(--fl-{$scale}-900)";
        }
        $vars['--formie-neutral-450'] = 'color-mix(in srgb, var(--fl-neutral-400), var(--fl-neutral-500))';

        return $vars + [
            '--formie-color-primary' => 'var(--fl-form-accent, var(--fl-primary-500))',
            '--formie-color-primary-hover' => 'var(--fl-form-accent-hover, var(--fl-primary-600))',
            '--formie-color-primary-border' => 'var(--fl-form-accent-hover, var(--fl-primary-600))',
            // Its titles and texts, in the ink tokens of the same stops (resources/css/grounds.css), so a form inside a
            // Section's dark or brand band lightens with the band. Its default and secondary buttons paint Formie's light
            // grey or white, so their text keeps the page's heading; a link button sits on the band, as a link does.
            '--formie-color-heading' => 'var(--fl-form-heading, var(--fl-ink-strong))',
            '--formie-color-text' => 'var(--fl-form-text, var(--fl-ink-body))',
            '--formie-color-text-muted' => 'var(--fl-form-muted, var(--fl-ink-soft))',
            '--formie-button-text-color' => 'var(--fl-form-button-text, var(--fl-neutral-900))',
            '--formie-button-secondary-text-color' => 'var(--fl-form-button-text, var(--fl-neutral-900))',
            '--formie-button-link-text-color' => 'var(--fl-form-link, var(--fl-ink-accent))',
            '--formie-button-link-text-color-hover' => 'var(--fl-form-link-hover, var(--fl-ink-accent-strong))',
            // Formie's own control edge (neutral 400) and focus rings (300 at 45 %) fall below the 3:1 a field's edge and
            // a focus indicator need on a light background (WCAG 1.4.11).
            '--formie-color-border-control' => 'var(--fl-form-edge, var(--fl-neutral-500))',
            '--formie-color-focus-ring' => self::FOCUS,
            '--formie-shadow-focus' => self::focusRing(self::FOCUS),
            '--formie-shadow-danger-focus' => self::focusRing('var(--formie-color-danger)'),
            '--formie-button-shadow-focus' => self::focusRing(self::FOCUS),
            '--formie-button-primary-shadow-focus' => self::focusRing(self::FOCUS),
            '--formie-radius-sm' => 'var(--fl-radius-sm)',
            '--formie-radius-md' => 'var(--fl-form-radius, var(--fl-radius-md))',
            '--formie-radius-lg' => 'var(--fl-radius-lg)',
            '--formie-radius-full' => 'var(--fl-radius-full)',
            '--formie-border-radius' => 'var(--fl-form-radius, var(--fl-radius-md))',
        ];
    }

    // Pre:  none
    // Post: returns the stylesheet the adapter puts beside every form it renders, for what one variable cannot say:
    //       Formie's own white surfaces (its fields, current tab, enhanced select and error alert) keep the page's texts,
    //       errors and links inside a band, a field's text follows them (in Formie's layer, so a preset's colour still
    //       wins), a link takes the ink accent, the errors take a red that keeps AA on each tone (the closest tone's: each
    //       tone's rule also reads inside another tone, one class more specific), and in a dark or Brand
    //       band the survey's rows and ranked items, whose layout changes with the width, take the band's surface. On
    //       the page every value is the one Formie draws with the Brand. From Formie's 40rem, an inline submit the
    //       runtime has placed (HOOKS.md §12) sits at its measured offset in a row that no longer stretches its field,
    //       where Formie puts it at the bottom of a stretched row, below the field's error; in Formie's layer, so a
    //       preset's own classes on it still win.
    public static function styles(): string
    {
        return <<<'CSS'
            .formie-form :is(.formie-input, .formie-textarea, .formie-select, .formie-tab-current, .ts-wrapper, .formie-message-error) {
              --formie-color-heading: var(--fl-neutral-900);
              --formie-color-text: var(--fl-neutral-700);
              --formie-color-text-muted: var(--fl-neutral-600);
              --formie-color-danger: var(--formie-danger-600);
              --formie-color-danger-dark: var(--formie-danger-900);
              --fl-ink-accent: var(--fl-primary-500);
              --fl-ink-accent-strong: var(--fl-primary-600);
            }
            @layer formie-theme {
              .formie-form :is(.formie-input, .formie-textarea, .formie-select) { color: var(--formie-color-text); }
              @media (width >= 40rem) {
                .formie-form .formie-row[data-formie-row-submit-inline]:has(> [data-fl-form-inline="placed"]) { align-items: flex-start; }
                .formie-form .formie-row[data-formie-row-submit-inline] > [data-fl-form-inline="placed"] { justify-content: flex-start; padding-top: var(--fl-form-inline-offset); }
              }
            }
            .formie-form :is(a, .formie-link, .formie-address-location) {
              --formie-color-primary: var(--fl-form-link, var(--fl-ink-accent));
              --formie-color-primary-hover: var(--fl-form-link-hover, var(--fl-ink-accent-strong));
            }
            .fl-ground-tinted .formie-form, [class*="fl-ground-"] .fl-ground-tinted .formie-form { --formie-color-danger: var(--formie-danger-700); }
            :is(.fl-ground-dark, .fl-ground-brand) .formie-form, [class*="fl-ground-"] :is(.fl-ground-dark, .fl-ground-brand) .formie-form {
              --formie-button-ghost-background-hover: var(--fl-ink-surface);
              --formie-survey-likert-option-background: var(--fl-ink-surface);
              --formie-survey-likert-option-background-alt: transparent;
              --formie-survey-rank-item-background: var(--fl-ink-surface);
            }
            .fl-ground-dark .formie-form, [class*="fl-ground-"] .fl-ground-dark .formie-form { --formie-color-danger: var(--formie-danger-300); --formie-color-danger-dark: var(--formie-danger-200); }
            .fl-ground-brand .formie-form, [class*="fl-ground-"] .fl-ground-brand .formie-form { --formie-color-danger: var(--formie-danger-100); --formie-color-danger-dark: var(--formie-danger-50); }
            .fl-ground-page .formie-form, [class*="fl-ground-"] .fl-ground-page .formie-form {
              --formie-color-danger: var(--formie-danger-600);
              --formie-color-danger-dark: var(--formie-danger-900);
              --formie-button-ghost-background-hover: var(--formie-neutral-100);
              --formie-survey-likert-option-background: var(--formie-color-surface-muted);
              --formie-survey-likert-option-background-alt: var(--formie-color-surface);
              --formie-survey-rank-item-background: var(--formie-color-surface);
            }
            CSS;
    }

    // Pre:  $color is a CSS colour
    // Post: returns a focus ring of two colours (WCAG technique C40): the Brand's lightest neutral, then $color, so one of
    //       them stands out on whatever surrounds the control, light or dark
    private static function focusRing(string $color): string
    {
        return "0 0 0 2px var(--fl-neutral-50), 0 0 0 4px {$color}";
    }
}
